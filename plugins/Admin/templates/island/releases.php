<?php
/**
 * @var \App\View\IslandTemplateView $this
 * @var list<\App\Service\RepositoryReleaseStatus> $repositories
 */
$checkedAt = null;
$pending = 0;
foreach ($repositories as $repository) {
    foreach ($repository->branches as $status) {
        $pending += $status->hasUnreleased() ? 1 : 0;
        if ($status->checkedAt !== null && ($checkedAt === null || $status->checkedAt < $checkedAt)) {
            $checkedAt = $status->checkedAt;
        }
    }
}
?>
<div x-data="{ pendingOnly: false }">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="mb-2 text-3xl font-bold"><?= __('Unreleased changes') ?></h1>
            <p class="opacity-70"><?= __('Commits on CakePHP core and plugin branches that are not part of a release yet.') ?></p>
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
    <?php else : ?>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <p class="font-medium" role="status">
                <?= $pending > 0
                    ? __n('{0} branch has unreleased commits.', '{0} branches have unreleased commits.', $pending, $this->Number->format($pending))
                    : __('Every branch is released.') ?>
            </p>
            <label class="label cursor-pointer gap-2 text-sm">
                <input type="checkbox" class="toggle toggle-sm" x-model="pendingOnly">
                <?= __('Only branches with unreleased commits') ?>
            </label>
        </div>
    <?php endif; ?>
    <div class="space-y-6">
        <?php foreach ($repositories as $repository) :
            $id = 'release-' . md5($repository->repository);
            $unreleased = $repository->unreleased(); ?>
            <section class="overflow-x-auto rounded-box border border-base-300 bg-base-100" aria-labelledby="<?= $id ?>"
                <?= $unreleased === 0 && $repository->error === null ? 'x-show="!pendingOnly"' : '' ?>>
                <h2 id="<?= $id ?>" class="flex items-center gap-2 border-b border-base-300 px-4 py-3 font-semibold">
                    <a class="link link-hover" href="https://github.com/<?= h($repository->repository) ?>" target="_blank" rel="noopener"><?= h($repository->repository) ?></a>
                    <?php if ($unreleased > 0) : ?>
                        <span class="badge badge-sm badge-soft badge-warning font-normal">
                            <?= __n('{0} unreleased commit', '{0} unreleased commits', $unreleased, $this->Number->format($unreleased)) ?>
                        </span>
                    <?php endif; ?>
                </h2>
                <?php if ($repository->error !== null) : ?>
                    <p class="px-4 py-3 text-sm text-error"><?= h($repository->error) ?></p>
                <?php elseif ($repository->branches === []) : ?>
                    <p class="px-4 py-3 text-sm opacity-60"><?= __('No version branches found.') ?></p>
                <?php else : ?>
                <table class="table min-w-[48rem] table-fixed">
                    <?php // A fixed layout keeps columns aligned across the separate repository tables. ?>
                    <colgroup>
                        <col class="w-[22%]">
                        <col class="w-[26%]">
                        <col class="w-[32%]">
                        <col class="w-[20%]">
                    </colgroup>
                    <thead><tr>
                        <th><?= __('Branch') ?></th>
                        <th><?= __('Latest release') ?></th>
                        <th><?= __('Unreleased') ?></th>
                        <th><?= __('Last commit') ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($repository->branches as $status) : ?>
                            <tr data-branch="<?= h($repository->repository . ':' . $status->branch) ?>"
                                <?= $status->hasUnreleased() || $status->error !== null ? '' : 'x-show="!pendingOnly"' ?>>
                                <td class="font-mono font-semibold break-words">
                                    <a class="link link-hover" href="<?= h($status->commitUrl()) ?>" target="_blank" rel="noopener"><?= h($status->branch) ?></a>
                                    <?php if ($repository->isDefault($status)) : ?>
                                        <span class="badge badge-xs badge-outline ml-1 font-sans font-normal"><?= __('default') ?></span>
                                    <?php endif; ?>
                                    <?php if ($status->error !== null) : ?>
                                        <div class="mt-1 font-sans text-xs font-normal text-error"><?= h($status->error) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($status->tag !== null) : ?>
                                        <a class="link link-hover font-mono" href="<?= h((string)$status->releaseUrl()) ?>" target="_blank" rel="noopener"><?= h($status->tag) ?></a>
                                        <?php if ($status->releasedAt !== null) : ?>
                                            <time class="block text-xs opacity-60" datetime="<?= h($status->releasedAt->toIso8601String()) ?>"><?= h($status->releasedAt->timeAgoInWords()) ?></time>
                                        <?php endif; ?>
                                    <?php elseif ($status->olderTagsSkipped) : ?>
                                        <span class="opacity-60" title="<?= h(__('Only the 100 most recent tags are searched.')) ?>"><?= __('None among recent tags') ?></span>
                                    <?php else : ?>
                                        <span class="opacity-60"><?= __('No release yet') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-sm">
                                    <?php if ($status->hasUnreleased()) : ?>
                                        <a class="badge badge-soft badge-warning hover:underline" href="<?= h((string)$status->compareUrl()) ?>" target="_blank" rel="noopener">
                                            <?= __n('{0} commit', '{0} commits', (int)$status->unreleased, $this->Number->format((int)$status->unreleased)) ?>
                                        </a>
                                    <?php elseif ($status->unreleased === 0) : ?>
                                        <span class="badge badge-soft badge-success"><?= __('Released') ?></span>
                                    <?php else : ?>
                                        <span class="opacity-60">—</span>
                                    <?php endif; ?>
                                    <?php if ((int)$status->notMerged > 0) : ?>
                                        <div class="mt-1 text-xs text-warning">
                                            <?= __n(
                                                '{1} has {0} commit not on this branch',
                                                '{1} has {0} commits not on this branch',
                                                (int)$status->notMerged,
                                                $this->Number->format((int)$status->notMerged),
                                                (string)$status->tag,
                                            ) ?>
                                        </div>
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
