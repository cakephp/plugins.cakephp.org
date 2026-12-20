<?php
/** @var \App\View\AppView $this */
$controller = $this->getRequest()->getParam('controller');
$navigation = [
    'Users' => ['admin:users', __('Users'), 'M15 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2 M13 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0 M17 3.5a4 4 0 0 1 0 7.5 M21 21v-2a4 4 0 0 0-3-3.87'],
    'FeaturedPlugins' => ['admin:featured', __('Featured plugins'), 'm12 2 3.1 6.4 7 1-5.05 4.95 1.2 7L12 18l-6.25 3.35 1.2-7L1.9 9.4l7-1z'],
    'CoreBranches' => ['admin:core-branches', __('Core and plugin branches'), 'M6 3v12 M9 18a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M21 6a3 3 0 1 1-6 0 3 3 0 1 1 6 0 M18 9a9 9 0 0 1-9 9'],
    'Releases' => ['admin:releases', __('Unreleased changes'), 'M3 3h9l9 9-9 9-9-9V3z M9 7.5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0'],
];
?>
<aside id="admin-sidebar" class="flex min-h-full w-72 flex-col border-r border-base-300 bg-base-100 px-4 pb-5 motion-reduce:transition-none">
    <div class="admin-brand flex h-16 shrink-0 items-center justify-between gap-2">
        <a href="/" class="flex items-center gap-3 px-2 text-xl font-bold tracking-tight text-base-content" aria-label="<?= __('CakePHP Plugins') ?>" x-interact:navigate>
            <?= $this->element('cake_icon') ?>
            <span class="admin-label"><?= __('Plugins') ?></span>
        </a>
        <button type="button" class="icon-button btn btn-ghost lg:hidden" aria-label="<?= __('Close navigation') ?>" x-ref="close" @click="closeDrawer">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
    </div>
    <nav class="mt-5 space-y-1" aria-label="<?= __('Admin navigation') ?>">
        <?php foreach ($navigation as $name => [$route, $label, $path]) : ?>
            <a href="<?= $this->Url->build(['_name' => $route]) ?>" class="admin-link" title="<?= h($label) ?>"
                <?= $controller === $name ? 'aria-current="page"' : '' ?> x-interact:navigate>
                <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="<?= h($path) ?>"/>
                </svg>
                <span class="admin-label"><?= h($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <footer class="mt-auto pt-8">
        <a href="/" class="admin-link mb-3" title="<?= __('View site') ?>" x-interact:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M14 4h6v6M20 4l-9 9M10 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-4"/>
            </svg>
            <span class="admin-label"><?= __('View site') ?></span>
        </a>
        <div class="admin-footer-row flex items-center gap-3 border-t border-base-300 pt-4 pl-2">
            <span class="relative grid size-8 shrink-0 place-items-center overflow-hidden rounded-full bg-primary/10 text-sm font-semibold text-primary"
                  title="@<?= h($this->User->username()) ?>" x-data="{ failed: false }">
                <span aria-hidden="true"><?= h(mb_strtoupper(mb_substr((string)$this->User->username(), 0, 1))) ?></span>
                <?= $this->User->avatar(80, [
                    'class' => 'absolute inset-0 size-8 object-cover',
                    'alt' => '',
                    'x-show' => '!failed',
                    'x-init' => 'failed = $el.complete && $el.naturalWidth === 0',
                    '@error' => 'failed = true',
                ]) ?>
            </span>
            <div class="admin-label min-w-0 grow text-sm">
                <p class="truncate font-semibold"><?= h($this->User->displayName()) ?></p>
                <p class="truncate text-muted">@<?= h($this->User->username()) ?></p>
            </div>
            <a href="<?= $this->Url->build(['plugin' => false, 'prefix' => false, 'controller' => 'Users', 'action' => 'logout']) ?>"
               class="icon-button btn btn-ghost" aria-label="<?= __('Sign out') ?>" title="<?= __('Sign out') ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5M9 12h12m-5-5 5 5-5 5"/>
                </svg>
            </a>
        </div>
    </footer>
</aside>
