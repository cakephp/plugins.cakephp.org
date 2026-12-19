<?php
/**
 * @var \App\View\IslandTemplateView $this
 * @var list<\App\Service\CoreRepositoryStatus> $repositories
 */
$checkedAt = null;
// Bars share one scale so divergence is comparable across repositories.
$maxDivergence = 1;
foreach ($repositories as $repository) {
    foreach ($repository->branches as $status) {
        $maxDivergence = max($maxDivergence, (int)$status->behind, (int)$status->ahead);
        if ($status->checkedAt !== null && ($checkedAt === null || $status->checkedAt < $checkedAt)) {
            $checkedAt = $status->checkedAt;
        }
    }
}
?>
<div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="mb-2 text-3xl font-bold"><?= __('Core and plugin branches') ?></h1>
            <p class="opacity-70"><?= __('CI status and merge-up state of CakePHP core and plugin branches.') ?></p>
        </div>
        <div class="flex items-center gap-3">
            <?php if ($checkedAt !== null) : ?>
                <span class="text-sm opacity-60"><?= __('Checked {0}', $checkedAt->timeAgoInWords()) ?></span>
            <?php endif; ?>
            <button type="button" class="btn btn-primary" @click="$server.call('refresh')" :disabled="$server.pending()">
                <span class="loading loading-spinner loading-sm" x-show="$server.pending()" x-cloak aria-hidden="true"></span>
                <?= __('Refresh') ?>
            </button>
        </div>
    </div>
    <div role="alert" class="alert alert-error mb-5" x-show="$server.error" x-cloak>
        <?= __('The request failed. Reload this page to check your access and try again.') ?>
    </div>
    <?php if ($repositories === []) : ?>
        <div class="rounded-box border border-base-300 bg-base-100 p-10 text-center opacity-60">
            <?= __('No repositories configured. Add them to {0} in config/app.php.', 'CoreBranches.repositories') ?>
        </div>
    <?php endif; ?>
    <div class="space-y-6">
        <?php foreach ($repositories as $repository) :
            $id = 'repo-' . md5($repository->repository); ?>
            <section class="overflow-x-auto rounded-box border border-base-300 bg-base-100" aria-labelledby="<?= $id ?>">
                <h2 id="<?= $id ?>" class="border-b border-base-300 px-4 py-3 font-semibold">
                    <a class="link link-hover" href="https://github.com/<?= h($repository->repository) ?>" target="_blank" rel="noopener"><?= h($repository->repository) ?></a>
                </h2>
                <?php if ($repository->error !== null) : ?>
                    <p class="px-4 py-3 text-sm text-error"><?= h($repository->error) ?></p>
                <?php elseif ($repository->branches === []) : ?>
                    <p class="px-4 py-3 text-sm opacity-60"><?= __('No version branches found.') ?></p>
                <?php else : ?>
                <table class="table min-w-[52rem] table-fixed">
                    <?php // A fixed layout keeps columns aligned across the separate repository tables. ?>
                    <colgroup>
                        <col class="w-[22%]">
                        <col class="w-[11%]">
                        <col class="w-[13%]">
                        <col class="w-[34%]">
                        <col class="w-[20%]">
                    </colgroup>
                    <thead><tr>
                        <th><?= __('Branch') ?></th>
                        <th><?= __('CI') ?></th>
                        <th><?= __('Compared to') ?></th>
                        <th class="text-center"><?= __('Behind | Ahead') ?></th>
                        <th><?= __('Last commit') ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($repository->branches as $status) : ?>
                            <tr data-branch="<?= h($repository->repository . ':' . $status->branch) ?>">
                                <td class="font-mono font-semibold break-words">
                                    <a class="link link-hover" href="<?= h($status->commitUrl()) ?>" target="_blank" rel="noopener"><?= h($status->branch) ?></a>
                                    <?php if ($repository->isDefault($status)) : ?>
                                        <span class="badge badge-xs badge-outline ml-1 font-sans font-normal"><?= __('default') ?></span>
                                    <?php endif; ?>
                                    <?php if ($status->error !== null) : ?>
                                        <div class="mt-1 font-sans text-xs font-normal text-error"><?= h($status->error) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge badge-sm badge-soft <?= $status->ci->badgeClass() ?>"><?= h($status->ci->label()) ?></span></td>
                                <td class="font-mono"><?= $status->compareTo !== null ? h($status->compareTo) : '—' ?></td>
                                <td>
                                    <?php if ($status->behind === null || $status->ahead === null) : ?>
                                        <div class="text-center opacity-60">—</div>
                                    <?php else : ?>
                                        <?= $this->element('Admin.divergence', [
                                            'behind' => $status->behind,
                                            'ahead' => $status->ahead,
                                            'max' => $maxDivergence,
                                            'branch' => $status->branch,
                                            'compareTo' => (string)$status->compareTo,
                                            'compareUrl' => (string)$status->compareUrl(),
                                        ]) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-sm">
                                    <?php if ($status->committedAt !== null) : ?>
                                        <time datetime="<?= h($status->committedAt->toIso8601String()) ?>"><?= h($status->committedAt->timeAgoInWords()) ?></time>
                                        <span class="font-mono opacity-60"><?= h(substr((string)$status->sha, 0, 7)) ?></span>
                                    <?php else : ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
