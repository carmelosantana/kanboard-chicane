<?php
require_once 'tests/units/Base.php';

use Dom\HTMLDocument;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Middleware\ProjectAuthorizationMiddleware;
use Kanboard\Plugin\Chicane\Controller\RaceSettingsController;
use Kanboard\Plugin\Chicane\Model\RaceSettings;
use Kanboard\Plugin\Chicane\Plugin;
use KanboardTests\units\Base;

class SettingsContractTest extends Base
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->container['route']->enable();
        (new Plugin($this->container))->initialize();
    }

    public function testRaceSettingsRendersTheScopedSettingsContract(): void
    {
        $projectId = $this->managedProject();
        $settings = new RaceSettings($this->container);
        $this->assertTrue($settings->save($projectId, ['visibility' => 'public', 'window_days' => '14', 'units' => 'complexity']));
        $token = $settings->get($projectId)['token'];

        $html = $this->renderSettings($projectId, 'show');
        $this->assertSettingsContract($html, 'split', '.sidebar-content', 'project');

        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $page = $document->querySelector('.sidebar-content [data-slot="settings-page"]');
        $form = $page->querySelector('form[data-settings-form][method="post"]');
        $this->assertNotNull($form?->querySelector('input[name="csrf_token"]'));
        $this->assertSame('All changes saved', trim($form->querySelector('[data-part="state"][role="status"]')->textContent));
        $this->assertSame('Discard', trim($form->querySelector('button[type="button"][data-action="discard"]')->textContent));

        $sections = $page->querySelectorAll('[data-slot="settings-section"]');
        $this->assertCount(3, $sections);
        [$race, $share, $danger] = iterator_to_array($sections);
        $this->assertTrue($form->contains($race));
        $this->assertSame('Race track', trim($race->querySelector('h3')->textContent));
        $this->assertFalse($form->contains($share));
        $this->assertTrue($share->hasAttribute('data-own-actions'));
        $this->assertSame('Share link', trim($share->querySelector('h3')->textContent));
        $this->assertFalse($form->contains($danger));
        $this->assertSame('danger', $danger->getAttribute('data-tone'));
        $this->assertSame('Danger zone', trim($danger->querySelector('h3')->textContent));

        $rows = $race->querySelectorAll('[data-slot="setting"]');
        $this->assertCount(3, $rows);
        [$visibility, $window, $units] = iterator_to_array($rows);
        $this->assertSame('radio', $visibility->getAttribute('data-kind'));
        $this->assertSame('full', $visibility->getAttribute('data-width'));
        $this->assertSame('Visibility', trim($visibility->querySelector('span[data-part="label"]#chicane-visibility-label')->textContent));
        $description = $visibility->querySelector('[data-part="desc"]');
        $this->assertSame('Who can watch the race.', trim($description->textContent));
        $radios = $visibility->querySelector('[role="radiogroup"][aria-labelledby="chicane-visibility-label"]');
        $this->assertNotNull($radios);
        $this->assertSame($description->id, $radios->getAttribute('aria-describedby'));
        $this->assertCount(4, $visibility->querySelectorAll('input[type="radio"]'));
        $this->assertSame(RaceSettings::VISIBILITY, array_map(
            static fn ($radio) => $radio->getAttribute('value'),
            iterator_to_array($radios->querySelectorAll('input[type="radio"][name="visibility"]'))
        ));
        $this->assertSame('public', $radios->querySelector('input[checked]')->getAttribute('value'));

        $this->assertSame('xs', $window->getAttribute('data-width'));
        $this->assertSame('Window', trim($window->querySelector('label[for="form-window_days"]')->textContent));
        $this->assertSame('How far back finished laps and activity are shown. 1 to 365.', trim($window->querySelector('[data-part="desc"]')->textContent));
        $withUnit = $window->querySelector('[data-part="with-unit"]');
        $this->assertSame('days', trim($withUnit->textContent));
        $this->assertSame('14', $withUnit->querySelector('input[type="number"][name="window_days"]')->getAttribute('value'));

        $this->assertSame('lg', $units->getAttribute('data-width'));
        $this->assertSame('Units', trim($units->querySelector('label[for="form-units"]')->textContent));
        $this->assertSame('How the track and the summary measure distance.', trim($units->querySelector('[data-part="desc"]')->textContent));
        $this->assertSame('complexity', $units->querySelector('select[name="units"] option[selected]')->getAttribute('value'));

        $readOnly = $share->querySelectorAll('[data-slot="setting"][data-kind="readonly"]');
        $this->assertCount(2, $readOnly);
        foreach ([['Share link', ''], ['Summary JSON', '/summary.json']] as $index => [$label, $suffix]) {
            $row = $readOnly->item($index);
            $input = $row->querySelector('input[type="text"][readonly].auto-select');
            $this->assertNotNull($input);
            $this->assertSame($input->id, $row->querySelector('label')->getAttribute('for'));
            $this->assertSame($label, trim($row->querySelector('label')->textContent));
            $this->assertSame('http://localhost/race/'.$token.$suffix, $input->getAttribute('value'));
        }

        foreach ([$visibility, $window, $units, ...iterator_to_array($readOnly)] as $row) {
            $error = $row->querySelector('[data-part="error"][hidden]');
            $this->assertNotNull($error);
            $this->assertSame('', trim($error->textContent));
        }

        $confirm = $danger->querySelector('[data-slot="setting"][data-kind="action"] [data-part="control"] a.js-modal-confirm');
        $this->assertNotNull($confirm);
        $this->assertSame('Replace share link…', trim($confirm->textContent));
        $this->assertSame('/?controller=RaceSettingsController&action=confirmRotate&plugin=Chicane&project_id='.$projectId, $confirm->getAttribute('href'));
    }

    public function testInvalidWindowShowsAnInlineErrorWithoutSaving(): void
    {
        $projectId = $this->managedProject();
        $settings = new RaceSettings($this->container);
        $before = $settings->get($projectId);
        $html = $this->renderSettings($projectId, 'save', [
            'visibility' => 'public', 'window_days' => 'invalid', 'units' => 'complexity',
            'csrf_token' => $this->container['token']->getCSRFToken(),
        ]);
        $this->assertSame($before, $settings->get($projectId));

        $page = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $input = $page->querySelector('input[name="window_days"][aria-invalid="true"]');
        $this->assertNotNull($input);
        $this->assertSame('invalid', $input->getAttribute('value'));
        $error = $input->closest('[data-slot="setting"]')->querySelector('[data-part="error"]:not([hidden])');
        $this->assertNotNull($error);
        $this->assertNotSame('', trim($error->textContent));
        $this->assertContains($error->id, explode(' ', $input->getAttribute('aria-describedby')));
        $this->assertNotNull($page->querySelector('input[name="visibility"][value="public"][checked]'));
        $this->assertNotNull($page->querySelector('select[name="units"] option[value="complexity"][selected]'));
        $this->assertSame('1 field needs fixing', trim($page->querySelector('[data-slot="save-bar"] [data-part="state"]')->textContent));
    }

    public function testKitModulesRequestSettingsOnlyForTheSettingsController(): void
    {
        foreach ([
            ['RaceSettingsController', 'show', 'Chicane', ['settings']],
            ['RaceSettingsController', 'save', 'Chicane', ['settings']],
            ['RaceSettingsController', 'rotate', 'Chicane', []],
            ['RaceSettingsController', 'confirmRotate', 'Chicane', []],
            ['RaceController', 'show', 'Chicane', []],
            ['RaceShareController', 'show', 'Chicane', []],
            ['DashboardController', 'show', '', []],
            ['RaceSettingsController', 'show', 'AnotherPlugin', []],
        ] as [$controller, $action, $plugin, $expected]) {
            $this->route($controller, $action, $plugin);
            $router = $this->container['router'];
            $requested = [];
            $this->container['hook']->merge('kit:modules', $requested, [$router->getController(), $router->getPlugin() ?: null]);
            $this->assertSame($expected, $requested, "$plugin $controller::$action");
        }
    }

    private function managedProject(): int
    {
        $projectId = $this->container['projectModel']->create(['name' => 'Track']);
        $userId = $this->container['userModel']->create(['username' => 'manager', 'role' => Role::APP_USER]);
        $this->assertTrue($this->container['projectUserRoleModel']->addUser($projectId, $userId, Role::PROJECT_MANAGER));
        $this->container['userSession']->initialize($this->container['userModel']->getById($userId));
        return $projectId;
    }

    private function renderSettings(int $projectId, string $action, array $post = []): string
    {
        $this->route('RaceSettingsController', $action, 'Chicane', $projectId, $post);
        (new ProjectAuthorizationMiddleware($this->container))->execute();

        $html = '';
        $response = $this->createMock(Response::class);
        $response->expects($this->once())->method('html')->willReturnCallback(
            static function (string $body) use (&$html): void {
                $html = $body;
            }
        );
        $this->container['response'] = $response;
        (new RaceSettingsController($this->container))->$action();
        return $html;
    }

    private function route(string $controller, string $action, string $plugin, int $projectId = 0, array $post = []): void
    {
        $this->container['request'] = new Request(
            $this->container,
            ['REQUEST_METHOD' => $post === [] ? 'GET' : 'POST'],
            compact('controller', 'action', 'plugin') + ['project_id' => $projectId],
            $post,
            [],
            []
        );
        $this->container['router']->dispatch();
    }

    private function assertSettingsContract(string $html, string $layout, string $contentSelector, ?string $scope = null): void
    {
        $document = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $content = $document->querySelector($contentSelector);
        $this->assertNotNull($content);
        $pages = $content->querySelectorAll('[data-slot="settings-page"]');
        $this->assertCount(1, $pages);
        $page = $pages->item(0);
        $this->assertContains($layout, ['split', 'indexed']);
        $this->assertSame($layout, $page->getAttribute('data-layout'));
        if ($scope === null) {
            $this->assertFalse($page->hasAttribute('data-scope'));
        } else {
            $this->assertSame($scope, $page->getAttribute('data-scope'));
        }

        $forms = $content->querySelectorAll('form[data-settings-form]');
        $this->assertCount(1, $forms);
        $form = $forms->item(0);
        $this->assertTrue($page->contains($form));
        $bars = $content->querySelectorAll('[data-slot="save-bar"]');
        $this->assertCount(1, $bars);
        $bar = $bars->item(0);
        $this->assertTrue($form->contains($bar));
        $this->assertTrue($bar->classList->contains('form-actions'));
        $submit = $bar->querySelector('button[type="submit"]');
        $this->assertNotNull($submit);
        $this->assertSame('Save', trim($submit->textContent));

        $settings = $page->querySelectorAll('[data-slot="setting"]');
        $this->assertGreaterThan(0, $settings->length);
        foreach ($settings as $setting) {
            $description = $setting->querySelector('[data-part="desc"].form-help');
            $this->assertNotNull($description);
            $this->assertNotSame('', trim($description->textContent));
            $width = $setting->getAttribute('data-width');
            $widthOptional = in_array($setting->getAttribute('data-kind'), ['toggle', 'action', 'readonly'], true);
            if (!$widthOptional || $setting->hasAttribute('data-width')) {
                $this->assertContains($width, ['xs', 'sm', 'md', 'lg', 'full']);
            }
        }

        foreach ($content->querySelectorAll('label[for]') as $label) {
            $id = $label->getAttribute('for');
            $this->assertNotNull($document->getElementById($id), 'Missing control for label targeting ' . $id);
        }
        $this->assertCount(0, $content->querySelectorAll('[style]'));
    }
}
