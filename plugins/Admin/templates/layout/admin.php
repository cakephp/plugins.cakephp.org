<?php
/**
 * @var \App\View\AppView $this
 */
$theme = $this->getRequest()->getCookie('theme') === 'cakephp-dark' ? 'cakephp-dark' : 'cakephp';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= h($theme) ?>">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h($this->fetch('title')) ?> · CakePHP Plugins Admin</title>
    <?= $this->Html->meta('icon') ?>
    <?= $this->Vite->css([
        'files' => ['resources/css/style.css'],
        'block' => false,
        'attributes' => [
            'x-interact:asset' => 'reload',
            'timestamp' => false,
        ],
    ]) ?>
    <?= $this->Vite->script([
        'files' => ['resources/ts/app.ts'],
        'block' => false,
        'attributes' => [
            'x-interact:asset' => 'reload',
            'timestamp' => false,
        ],
    ]) ?>
    <?= $this->fetch('script') ?>
</head>
<body class="admin-shell bg-base-200 text-base-content">
    <a class="skip-link" href="#admin-content"><?= __('Skip to content') ?></a>
    <div class="drawer lg:drawer-open" x-data="adminNavigation" @keydown.escape="closeDrawer" @resize.window="onResize" :data-compact="compact">
        <input id="admin-drawer" type="checkbox" class="drawer-toggle" x-model="open" tabindex="-1" aria-hidden="true">
        <div class="drawer-content min-w-0" :inert="open">
            <header class="navbar gap-3 border-b border-base-300 bg-base-100 px-4 md:px-6">
                <button type="button" class="icon-button btn btn-ghost hidden lg:inline-flex" aria-controls="admin-sidebar"
                        aria-label="<?= __('Compact sidebar') ?>" title="<?= __('Compact sidebar') ?>" :aria-pressed="compact" @click="toggleCompact">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M9 4v16"/>
                    </svg>
                </button>
                <button type="button" class="icon-button btn btn-ghost lg:hidden" aria-label="<?= __('Open navigation') ?>"
                        aria-controls="admin-sidebar" :aria-expanded="open" x-ref="trigger" @click="openDrawer">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <nav aria-label="<?= __('Breadcrumb') ?>" class="flex min-w-0 items-center gap-3 text-sm">
                    <?= $this->Html->link(__('Administration'), ['_name' => 'admin:home'], [
                        'class' => 'hidden text-muted hover:text-primary sm:inline',
                        'x-interact:navigate' => '',
                    ]) ?>
                    <svg class="hidden size-4 text-control sm:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="m9 6 6 6-6 6"/>
                    </svg>
                    <span class="truncate font-semibold" aria-current="page"><?= h($this->fetch('title')) ?></span>
                </nav>
                <div class="ml-auto">
                    <?= $this->Interact->render('ThemeToggle', key: 'admin-theme') ?>
                </div>
            </header>
            <main id="admin-content" class="mx-auto w-full max-w-7xl p-4 md:p-8" tabindex="-1">
                <?= $this->Flash->render() ?>
                <?= $this->fetch('content') ?>
            </main>
        </div>
        <div class="drawer-side z-40">
            <div class="drawer-overlay" @click="closeDrawer" aria-hidden="true"></div>
            <?= $this->element('Admin.sidebar') ?>
        </div>
    </div>
</body>
</html>
