<?php
/**
 * @var \App\View\IslandTemplateView $this
 */
?>
<div>
    <h1 class="mb-2 text-3xl font-bold"><?= __('Unreleased changes') ?></h1>
    <p class="mb-6 opacity-70"><?= __('Commits on CakePHP core and plugin branches that are not part of a release yet.') ?></p>
    <div x-show="!$server.error">
        <span class="sr-only" role="status"><?= __('Loading releases from GitHub…') ?></span>
        <div aria-hidden="true" class="space-y-3 [&_.skeleton]:motion-reduce:animate-none">
            <?php for ($i = 0; $i < 6; $i++) : ?>
                <div class="skeleton h-12 w-full"></div>
            <?php endfor; ?>
        </div>
    </div>
    <div role="alert" class="alert alert-error" x-show="$server.error" x-cloak>
        <span><?= __('Release status could not be loaded.') ?></span>
        <button type="button" class="btn btn-sm" @click="$server.sync()" :disabled="$server.busy"><?= __('Retry') ?></button>
    </div>
</div>
