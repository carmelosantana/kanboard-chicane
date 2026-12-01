<div class="page-header">
    <h2><?= t('Replace share link') ?></h2>
</div>

<div class="confirm">
    <p class="alert alert-info"><?= t('People outside the project lose the old link at once; share the new one with anyone who should keep watching.') ?></p>
    <form method="post" action="<?= $this->url->href('RaceSettingsController', 'rotate', ['plugin' => 'Chicane', 'project_id' => $project['id']]) ?>">
        <?= $this->form->csrf() ?>
        <input type="hidden" name="confirmed" value="1">
        <?= $this->modal->submitButtons(['submitLabel' => t('Replace share link'), 'color' => 'red']) ?>
    </form>
</div>
