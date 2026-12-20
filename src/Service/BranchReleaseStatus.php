<?php
declare(strict_types=1);

namespace App\Service;

use Cake\I18n\DateTime;

/**
 * How far one version branch has moved past its latest release, as reported by GitHub.
 */
final readonly class BranchReleaseStatus
{
    /**
     * @param string $repository Repository in owner/name form.
     * @param string $branch The version branch.
     * @param string|null $tag Latest release tag of the branch's version line, null when there is none yet.
     * @param int|null $unreleased Commits on $branch missing from $tag.
     * @param int|null $notMerged Commits on $tag missing from $branch: the release was cut elsewhere and not merged back.
     * @param string|null $error Why GitHub data is incomplete, if it is.
     * @param bool $olderTagsSkipped Without $tag: older tags were not searched, so a release may still exist.
     */
    public function __construct(
        public string $repository,
        public string $branch,
        public ?string $tag = null,
        public ?DateTime $releasedAt = null,
        public ?int $unreleased = null,
        public ?int $notMerged = null,
        public ?string $sha = null,
        public ?DateTime $committedAt = null,
        public ?string $error = null,
        public ?DateTime $checkedAt = null,
        public bool $olderTagsSkipped = false,
    ) {
    }

    /**
     * Commits wait on this branch for a release.
     */
    public function hasUnreleased(): bool
    {
        return $this->unreleased !== null && $this->unreleased > 0;
    }

    /**
     * GitHub page of the branch head.
     */
    public function commitUrl(): string
    {
        return $this->sha !== null
            ? sprintf('https://github.com/%s/commit/%s', $this->repository, $this->sha)
            : sprintf('https://github.com/%s/tree/%s', $this->repository, $this->branch);
    }

    /**
     * GitHub release (or bare tag) page of $tag.
     */
    public function releaseUrl(): ?string
    {
        return $this->tag !== null
            ? sprintf('https://github.com/%s/releases/tag/%s', $this->repository, rawurlencode($this->tag))
            : null;
    }

    /**
     * GitHub page listing the commits on $branch since $tag.
     */
    public function compareUrl(): ?string
    {
        return $this->tag !== null
            ? sprintf('https://github.com/%s/compare/%s...%s', $this->repository, rawurlencode($this->tag), $this->branch)
            : null;
    }
}
