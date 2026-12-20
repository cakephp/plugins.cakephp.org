<?php
/** @var \App\View\AppView $this */
?>
<a class="inline-flex shrink-0 items-center gap-2.5 font-bold tracking-[-0.02em] text-base-content no-underline hover:text-base-content"
   href="<?= $this->Url->build('/') ?>" x-interact:navigate.hover aria-label="<?= __('CakePHP Plugins home') ?>">
    <?= $this->element('cake_icon') ?>
    <span>CakePHP <span class="font-[450] text-muted max-[384px]:hidden">Plugins</span></span>
</a>
