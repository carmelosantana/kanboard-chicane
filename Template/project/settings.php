<?php
$labels = [
    'off' => t('Off — no race view'),
    'members' => t('Members — project members only'),
    'public' => t('Public — anyone with the share link'),
    'map_only' => t('Map only — share link shows the track without task details'),
];
$unitLabels = [
    'subtask' => t('Subtasks — each subtask is one unit, a task without subtasks is one'),
    'complexity' => t('Complexity — the larger of the task score and its subtask count'),
];
$values = $values ?? $settings;
$errors = $errors ?? [];
$errorCount = count($errors);
$controlAttributes = static function (string $field) use ($errors): array {
    $descId = 'chicane-'.$field.'-desc';
    if (isset($errors[$field])) {
        return ['aria-describedby="'.$descId.' chicane-'.$field.'-error"', 'aria-invalid="true"'];
    }
    return ['aria-describedby="'.$descId.'"'];
};
$renderError = function (string $field) use ($errors): void {
    $message = $errors[$field] ?? '';
    ?>
    <p data-part="error" id="chicane-<?= $field ?>-error"<?= $message === '' ? ' hidden' : '' ?>><?= $this->text->e($message) ?></p>
    <?php
};
$selectedUnits = $values['units'];
$unitOptions = array_intersect_key($unitLabels, array_flip($units));
if (isset($errors['units'])) {
    $selectedUnits = '';
    $unitOptions = ['' => t('Choose a unit')] + $unitOptions;
}
$windowDays = is_scalar($values['window_days']) ? (string) $values['window_days'] : '';
$shared = in_array($settings['visibility'], ['public', 'map_only'], true);
$routeParams = ['plugin' => 'Chicane', 'project_id' => $project['id']];
?>
<div class="page-header">
    <h2><?= t('Race track') ?></h2>
</div>

<div data-slot="settings-page" data-layout="split" data-scope="project">
    <form method="post" action="<?= $this->url->href('RaceSettingsController', 'save', $routeParams) ?>" autocomplete="off" data-settings-form>
        <?= $this->form->csrf() ?>

        <section data-slot="settings-section" id="chicane-race-settings">
            <header><h3><?= t('Race track') ?></h3></header>
            <div data-part="body">
                <div data-slot="setting" data-kind="radio" data-width="full">
                    <span data-part="label" id="chicane-visibility-label"><?= t('Visibility') ?></span>
                    <p class="form-help" data-part="desc" id="chicane-visibility-desc"><?= t('Who can watch the race.') ?></p>
                    <div data-part="control">
                        <div role="radiogroup" aria-labelledby="chicane-visibility-label" <?= implode(' ', $controlAttributes('visibility')) ?>>
                            <?php foreach ($visibilities as $visibility): ?>
                                <?php $radioId = 'chicane-visibility-'.$visibility; ?>
                                <label for="<?= $this->text->e($radioId) ?>">
                                    <input type="radio" id="<?= $this->text->e($radioId) ?>" name="visibility" value="<?= $this->text->e($visibility) ?>" required<?= $values['visibility'] === $visibility ? ' checked' : '' ?>>
                                    <?= $this->text->e($labels[$visibility]) ?>
                                </label>
                            <?php endforeach ?>
                        </div>
                        <?php $renderError('visibility'); ?>
                    </div>
                </div>

                <div data-slot="setting" data-width="xs">
                    <?= $this->form->label(t('Window'), 'window_days') ?>
                    <p class="form-help" data-part="desc" id="chicane-window_days-desc"><?= t('How far back finished laps and activity are shown. 1 to 365.') ?></p>
                    <div data-part="control">
                        <span data-part="with-unit">
                            <?= $this->form->number('window_days', ['window_days' => $windowDays], [], [
                                'min="1"', 'max="365"', 'required="required"', ...$controlAttributes('window_days'),
                            ]) ?>
                            <span><?= t('days') ?></span>
                        </span>
                        <?php $renderError('window_days'); ?>
                    </div>
                </div>

                <div data-slot="setting" data-width="lg">
                    <?= $this->form->label(t('Units'), 'units') ?>
                    <p class="form-help" data-part="desc" id="chicane-units-desc"><?= t('How the track and the summary measure distance.') ?></p>
                    <div data-part="control">
                        <?= $this->form->select('units', $unitOptions, ['units' => $selectedUnits], [], ['required', ...$controlAttributes('units')]) ?>
                        <?php $renderError('units'); ?>
                    </div>
                </div>
            </div>
        </section>

        <div class="form-actions" data-slot="save-bar">
            <span data-part="state" role="status"><?= match ($errorCount) {
                0 => t('All changes saved'),
                1 => t('1 field needs fixing'),
                default => t('%d fields need fixing', $errorCount),
            } ?></span>
            <button type="button" class="btn" data-action="discard"><?= t('Discard') ?></button>
            <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        </div>
    </form>

    <section data-slot="settings-section" id="chicane-share-link" data-own-actions>
        <header><h3><?= t('Share link') ?></h3></header>
        <?php if ($shared): ?>
            <?php
            $shareParams = ['plugin' => 'Chicane', 'token' => $settings['token']];
            $links = [
                'share_url' => ['show', t('Share link'), t('Anyone with this link can watch the race.')],
                'summary_url' => ['summary', t('Summary JSON'), t('Progress, distance to the finish and cars, for Chat or a script.')],
            ];
            ?>
            <div data-part="body">
                <?php foreach ($links as $field => [$action, $label, $description]): ?>
                    <div data-slot="setting" data-kind="readonly" data-width="full">
                        <?= $this->form->label($label, $field) ?>
                        <p class="form-help" data-part="desc" id="chicane-<?= $field ?>-desc"><?= $this->text->e($description) ?></p>
                        <div data-part="control">
                            <input type="text" id="form-<?= $field ?>" class="chicane-share-url auto-select" readonly value="<?= $this->text->e($this->url->to('RaceShareController', $action, $shareParams, '', true)) ?>" <?= implode(' ', $controlAttributes($field)) ?>>
                            <?php $renderError($field); ?>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        <?php else: ?>
            <div data-part="body">
                <p class="form-help"><?= t('The links appear when visibility is Public or Map only.') ?></p>
            </div>
        <?php endif ?>
    </section>

    <section data-slot="settings-section" id="chicane-danger-zone" data-tone="danger">
        <header><h3><?= t('Danger zone') ?></h3></header>
        <div data-part="body">
            <div data-slot="setting" data-kind="action">
                <span data-part="label"><?= t('Share link') ?></span>
                <p class="form-help" data-part="desc"><?= t('Replacing the share link also replaces the Summary JSON link.') ?></p>
                <div data-part="control">
                    <?= $this->url->icon('refresh', t('Replace share link…'), 'RaceSettingsController', 'confirmRotate', $routeParams, false, 'js-modal-confirm btn btn-red') ?>
                </div>
            </div>
        </div>
    </section>
</div>
