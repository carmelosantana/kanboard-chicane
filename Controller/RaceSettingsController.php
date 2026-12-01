<?php
namespace Kanboard\Plugin\Chicane\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Plugin\Chicane\Model\RaceSettings;

// Project-manager only (projectAccessMap in Plugin.php). Writes are POST + CSRF; project_id rides in the URL for the ACL middleware.
class RaceSettingsController extends BaseController
{
    public function show(): void
    {
        $this->renderSettings($this->getProject());
    }

    private function renderSettings(array $project, ?array $values = null, array $errors = []): void
    {
        $settings = (new RaceSettings($this->container))->get((int) $project['id']);
        $this->response->html($this->helper->layout->project('Chicane:project/settings', [
            'project' => $project,
            'settings' => $settings,
            'values' => $values ?? $settings,
            'errors' => $errors,
            'visibilities' => RaceSettings::VISIBILITY,
            'units' => RaceSettings::UNITS,
            'title' => t('Race track'),
        ]));
    }

    public function save(): void
    {
        $project = $this->postedProject();
        $fields = ['visibility' => '', 'window_days' => '', 'units' => ''];
        $values = array_intersect_key($this->request->getValues(), $fields) + $fields;
        $errors = [];
        if (! in_array($values['visibility'], RaceSettings::VISIBILITY, true)) {
            $errors['visibility'] = t('Choose a visibility option.');
        }
        if (! is_numeric($values['window_days'])) {
            $errors['window_days'] = t('Enter the window in days.');
        }
        if (! in_array($values['units'], RaceSettings::UNITS, true)) {
            $errors['units'] = t('Choose a unit of distance.');
        }
        if ($errors !== []) {
            $this->renderSettings($project, $values, $errors);
            return;
        }
        $ok = (new RaceSettings($this->container))->save((int) $project['id'], $values);
        $ok ? $this->flash->success(t('Race track settings saved.')) : $this->flash->failure(t('Unable to save the race track settings.'));
        $this->redirectToShow($project);
    }

    public function confirmRotate(): void
    {
        if ($this->request->getMethod() !== 'GET') {
            throw new AccessForbiddenException();
        }
        $this->response->html($this->template->render('Chicane:project/rotate_confirm', [
            'project' => $this->getProject(),
        ]));
    }

    public function rotate(): void
    {
        $project = $this->postedProject();
        if ($this->request->getRawValue('confirmed') !== '1') {
            $this->flash->failure(t('Nothing changed: confirm to replace the share link.'));
            $this->redirectToShow($project);
            return;
        }

        try {
            (new RaceSettings($this->container))->rotateToken((int) $project['id']);
            $this->flash->success(t('Share link replaced. The old link no longer works.'));
        } catch (\RuntimeException $e) {
            $this->logger->error($e->getMessage());
            $this->flash->failure(t('Unable to replace the share link. The current link still works.'));
        }
        $this->redirectToShow($project);
    }

    private function postedProject(): array
    {
        if (! $this->request->isPost()) {
            throw new AccessForbiddenException();
        }
        $this->checkCSRFForm();
        return $this->getProject();
    }

    private function redirectToShow(array $project): void
    {
        $this->response->redirect($this->helper->url->to('RaceSettingsController', 'show', ['plugin' => 'Chicane', 'project_id' => $project['id']]));
    }
}
