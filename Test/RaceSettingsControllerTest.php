<?php
require_once 'tests/units/Base.php';

use KanboardTests\units\Base;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Middleware\ProjectAuthorizationMiddleware;
use Kanboard\Model\ProjectModel;
use Kanboard\Plugin\Chicane\Controller\RaceSettingsController;
use Kanboard\Plugin\Chicane\Controller\RaceShareController;
use Kanboard\Plugin\Chicane\Model\RaceSettings;
use Kanboard\Plugin\Chicane\Model\RaceStateModel;
use Kanboard\Plugin\Chicane\Model\RaceSummary;
use Kanboard\Plugin\Chicane\Plugin;

// The settings form and share routes driven through their controllers, the way a browser posts and reads them.
class RaceSettingsControllerTest extends Base
{
    private int $pid;
    private RaceSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
        $this->pid = (new ProjectModel($this->container))->create(['name' => 'Track']);
        $this->settings = new RaceSettings($this->container);
    }

    public function testSavePersistsComplexityUnits(): void
    {
        $this->post(['visibility' => 'members', 'window_days' => '14', 'units' => 'complexity']);
        $this->assertSame(['members', 14, 'complexity'], $this->saved());
    }

    // Same as visibility and window: an invalid value rejects the whole save and nothing changes.
    public function testSaveRejectsUnknownUnits(): void
    {
        $this->post(['visibility' => 'public', 'window_days' => '14', 'units' => 'story_points']);
        $this->assertSame(['off', 30, 'subtask'], $this->saved());
    }

    public function testSettingsPageOffersBothUnits(): void
    {
        $this->settings->save($this->pid, ['units' => 'complexity']);
        $html = $this->page();
        $this->assertMatchesRegularExpression('/<select[^>]+name="units"/', $html);
        $this->assertStringContainsString('<option value="subtask"', $html);
        $this->assertMatchesRegularExpression('/<option value="complexity"[^>]*selected/', $html);
    }

    public function testSharedPageShowsCopyableShareAndSummaryUrls(): void
    {
        $token = $this->settings->get($this->pid)['token'];
        foreach (['public', 'map_only'] as $visibility) {
            $this->settings->save($this->pid, ['visibility' => $visibility]);
            $html = $this->page();
            foreach (['/race/'.$token, '/race/'.$token.'/summary.json'] as $path) {
                $this->assertMatchesRegularExpression('#<input[^>]+readonly[^>]+value="http://localhost'.preg_quote($path, '#').'"#', $html, $visibility.' '.$path);
            }
        }
    }

    public function testUnsharedPageShowsNoUrls(): void
    {
        $token = $this->settings->get($this->pid)['token'];
        foreach (['off', 'members'] as $visibility) {
            $this->settings->save($this->pid, ['visibility' => $visibility]);
            $this->assertStringNotContainsString($token, $this->page(), $visibility);
        }
    }

    public function testConfirmRotateNamesTheConsequenceAndPostsConfirmed(): void
    {
        $this->loginAs(Role::PROJECT_MANAGER);
        $before = $this->settings->get($this->pid);
        $query = 'project_id='.$this->pid;
        $this->useRequest(
            ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/chicane/settings/rotate/confirm?'.$query, 'QUERY_STRING' => $query],
            ['project_id' => $this->pid],
            []
        );
        $this->container['router']->dispatch();
        $this->assertSame('confirmRotate', $this->container['router']->getAction());
        (new ProjectAuthorizationMiddleware($this->container))->execute();
        (new RaceSettingsController($this->container))->confirmRotate();
        $html = $this->container['response']->body;
        $this->assertSame($before, $this->settings->get($this->pid));
        $this->assertStringContainsString('People outside the project lose the old link at once; share the new one with anyone who should keep watching.', $html);

        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $form = $document->querySelector('.confirm form[method="post"]');
        $this->assertNotNull($form);
        $this->assertSame('/?controller=RaceSettingsController&action=rotate&plugin=Chicane&project_id='.$this->pid, $form->getAttribute('action'));
        $this->assertNull($form->querySelector('input:not([type="hidden"])'));
        $csrf = $form->querySelector('input[type="hidden"][name="csrf_token"]')?->getAttribute('value');
        $this->assertNotEmpty($csrf);
        $confirmed = $form->querySelector('input[type="hidden"][name="confirmed"]')?->getAttribute('value');
        $this->assertSame('1', $confirmed);

        $this->settingsAction('rotate', ['csrf_token' => $csrf, 'confirmed' => $confirmed]);
        $this->assertNotSame($before['token'], $this->settings->get($this->pid)['token']);
        $this->assertSame(['off', 30, 'subtask'], $this->saved());
    }

    public function testRotateRefusesWithoutConfirmation(): void
    {
        $this->loginAs(Role::PROJECT_MANAGER);
        $before = $this->settings->get($this->pid);
        $csrf = $this->container['token']->getCSRFToken();
        $this->settingsAction('rotate', ['csrf_token' => $csrf]);
        $this->assertSame($before, $this->settings->get($this->pid));

        $this->assertSettingsActionForbidden('rotate', ['csrf_token' => $csrf, 'confirmed' => '1'], $before, 'GET');
    }

    public function testSaveRefusesANonManager(): void
    {
        $this->loginAs(Role::PROJECT_MEMBER);
        $before = $this->settings->get($this->pid);
        $csrf = $this->container['token']->getCSRFToken();
        $this->assertSettingsActionForbidden('save', [
            'csrf_token' => $csrf, 'visibility' => 'public', 'window_days' => '14', 'units' => 'complexity',
        ], $before);
        $this->assertSettingsActionForbidden('rotate', ['csrf_token' => $csrf, 'confirmed' => '1'], $before);
        $this->assertSettingsActionForbidden('confirmRotate', [], $before, 'GET');
    }

    public function testSaveRefusesAMissingCsrfToken(): void
    {
        $this->loginAs(Role::PROJECT_MANAGER);
        $before = $this->settings->get($this->pid);
        $this->assertSettingsActionForbidden('save', [
            'visibility' => 'public', 'window_days' => '14', 'units' => 'complexity',
        ], $before);
        $this->assertSettingsActionForbidden('rotate', ['confirmed' => '1'], $before);
    }

    public function testSummaryEndpointFollowsUnits(): void
    {
        $token = $this->settings->get($this->pid)['token'];
        $this->settings->save($this->pid, ['visibility' => 'public', 'units' => 'complexity']);
        $this->container['taskCreationModel']->create(['project_id' => $this->pid, 'title' => 'Hairpin', 'score' => 5]);

        $this->useRequest(['REQUEST_METHOD' => 'GET'], ['token' => $token], []);
        (new RaceShareController($this->container))->summary();
        $body = $this->container['response']->body;
        $summary = json_decode($body, true);

        // One open task, score 5, no subtasks: 5 units, none done until it closes.
        $this->assertSame(5, $summary['distance_to_finish']);
        $this->assertStringContainsString('"progress_pct":0.0', $body);
    }

    public function testSummaryAnswers304WhenOnlyTheTimeMoved(): void
    {
        $token = $this->settings->get($this->pid)['token'];
        $this->settings->save($this->pid, ['visibility' => 'public']);
        $this->container['taskCreationModel']->create(['project_id' => $this->pid, 'title' => 'Hairpin']);
        $settings = $this->settings->get($this->pid);
        // The same board as built an hour ago: only updated_at differs from what the controller builds now.
        $earlier = (new RaceStateModel($this->container))->build($this->pid, $settings['window_days'], time() - 3600);
        $etag = '"'.RaceSummary::etag(RaceSummary::build($earlier, 'full', $settings['units'])).'"';

        $this->useRequest(['REQUEST_METHOD' => 'GET', 'HTTP_IF_NONE_MATCH' => $etag], ['token' => $token], []);
        (new RaceShareController($this->container))->summary();

        $this->assertSame(304, $this->container['response']->code);
        $this->assertSame('', $this->container['response']->body);
    }

    // The token is resolved once per request; unknown tokens and unshared projects 404 on every share route.
    public function testShareRoutesResolveTheTokenOrNotFound(): void
    {
        $token = $this->settings->get($this->pid)['token'];
        foreach (['show', 'state', 'summary'] as $action) {
            foreach ([[$token, 'members'], [str_repeat('0', 64), 'public']] as [$probe, $visibility]) {
                $this->settings->save($this->pid, ['visibility' => $visibility]);
                $this->useRequest(['REQUEST_METHOD' => 'GET'], ['token' => $probe], []);
                (new RaceShareController($this->container))->$action();
                $this->assertSame(404, $this->container['response']->code, $action.' '.$visibility);
            }
        }

        $this->settings->save($this->pid, ['visibility' => 'map_only']);
        $this->useRequest(['REQUEST_METHOD' => 'GET'], ['token' => $token], []);
        (new RaceShareController($this->container))->state();
        $this->assertSame($this->pid, json_decode($this->container['response']->body, true)['project_id']);
    }

    private function post(array $values): void
    {
        $csrf = $this->container['token']->getCSRFToken();
        $this->useRequest(['REQUEST_METHOD' => 'POST'], ['project_id' => $this->pid], $values + ['csrf_token' => $csrf]);
        (new RaceSettingsController($this->container))->save();
    }

    private function loginAs(string $projectRole): void
    {
        $userId = $this->container['userModel']->create(['username' => $projectRole, 'role' => Role::APP_USER]);
        $this->assertTrue($this->container['projectUserRoleModel']->addUser($this->pid, $userId, $projectRole));
        $this->container['userSession']->initialize($this->container['userModel']->getById($userId));
    }

    private function settingsAction(string $action, array $post, string $method = 'POST'): void
    {
        $this->useRequest(['REQUEST_METHOD' => $method], [
            'controller' => 'RaceSettingsController', 'action' => $action,
            'plugin' => 'Chicane', 'project_id' => $this->pid,
        ], $post);
        $this->container['router']->dispatch();
        (new ProjectAuthorizationMiddleware($this->container))->execute();
        (new RaceSettingsController($this->container))->$action();
    }

    private function assertSettingsActionForbidden(string $action, array $post, array $before, string $method = 'POST'): void
    {
        try {
            $this->settingsAction($action, $post, $method);
            $this->fail($action.' should be forbidden');
        } catch (AccessForbiddenException) {
            $this->assertSame($before, $this->settings->get($this->pid));
        }
    }

    private function page(): string
    {
        return $this->container['template']->render('Chicane:project/settings', [
            'project' => $this->container['projectModel']->getById($this->pid),
            'settings' => $this->settings->get($this->pid),
            'visibilities' => RaceSettings::VISIBILITY,
            'units' => RaceSettings::UNITS,
        ]);
    }

    private function saved(): array
    {
        $s = $this->settings->get($this->pid);
        return [$s['visibility'], $s['window_days'], $s['units']];
    }

    private function useRequest(array $server, array $get, array $post): void
    {
        $server += ['SERVER_PROTOCOL' => 'HTTP/1.1'];
        $request = new Request($this->container, $server, $get, $post, ['none' => true], ['none' => true]);
        $this->container['request'] = $request;
        // Records the body instead of calling header(), which PHPUnit's CLI output turns into an error.
        $this->container['response'] = new class($this->container) extends Response {
            public string $body = '';
            public int $code = 200;
            public function withBody($body) { $this->body = $body; return parent::withBody($body); }
            public function status($statusCode) { $this->code = $statusCode; }
            public function send() {}
        };
    }
}
