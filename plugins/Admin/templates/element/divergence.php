<?php
/**
 * Diverging ahead/behind bar: behind grows left of the center line, ahead grows right.
 *
 * @var \App\View\AppView $this
 * @var int $behind Commits on $compareTo missing from $branch.
 * @var int $ahead Commits on $branch missing from $compareTo.
 * @var int $max Largest count on the page; every bar uses this scale.
 * @var string $branch
 * @var string $compareTo
 * @var string $compareUrl
 */
// Logarithmic, so a few commits stay distinguishable next to a major branch hundreds ahead.
$width = static fn(int $count): string => $count > 0 ? max(4, round(log1p($count) / log1p(max(1, $max)) * 100, 1)) . '%' : '0';
$label = __('{0} behind and {1} ahead of {2}', $this->Number->format($behind), $this->Number->format($ahead), $compareTo);
?>
<div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 text-xs tabular-nums"
     role="img" aria-label="<?= h($label) ?>" title="<?= h($label) ?>">
    <div class="flex items-center justify-end gap-1.5">
        <?php if ($behind > 0) : ?>
            <a class="link link-hover font-semibold text-warning" href="<?= h($compareUrl) ?>" target="_blank" rel="noopener"
               title="<?= h(__('Commits on {0} not yet merged into {1}', $compareTo, $branch)) ?>"><?= $this->Number->format($behind) ?></a>
        <?php else : ?>
            <span class="opacity-50">0</span>
        <?php endif; ?>
        <span class="flex h-2.5 min-w-8 flex-1 justify-end" aria-hidden="true">
            <span class="h-full rounded-l-sm bg-warning" style="width: <?= $width($behind) ?>"></span>
        </span>
    </div>
    <span class="h-5 w-px bg-base-content/40" aria-hidden="true"></span>
    <div class="flex items-center gap-1.5">
        <span class="flex h-2.5 min-w-8 flex-1" aria-hidden="true">
            <span class="h-full rounded-r-sm bg-base-content/35" style="width: <?= $width($ahead) ?>"></span>
        </span>
        <span class="<?= $ahead > 0 ? '' : 'opacity-50' ?>"><?= $this->Number->format($ahead) ?></span>
    </div>
</div>
