<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Enum\CiStatus;
use Cake\I18n\DateTime;

/**
 * A snapshot of one configured core plugin branch, as reported by GitHub.
 */
final readonly class CoreBranchStatus
{
    /**
     * @param string $repository Repository in owner/name form.
     * @param string $branch The tracked branch.
     * @param string|null $compareTo Branch the ahead/behind counts are measured against.
     * @param int|null $ahead Commits on $branch missing from $compareTo.
     * @param int|null $behind Commits on $compareTo missing from $branch.
     * @param string|null $error Why GitHub data is incomplete, if it is.
     */
    public function __construct(
        public string $repository,
        public string $branch,
        public ?string $compareTo,
        public CiStatus $ci = CiStatus::Unknown,
        public ?string $sha = null,
        public ?DateTime $committedAt = null,
        public ?int $ahead = null,
        public ?int $behind = null,
        public ?string $error = null,
        public ?DateTime $checkedAt = null,
    ) {
    }

    /**
     * GitHub page listing the head commit and its checks.
     */
    public function commitUrl(): string
    {
        return $this->sha !== null
            ? sprintf('https://github.com/%s/commit/%s', $this->repository, $this->sha)
            : sprintf('https://github.com/%s/tree/%s', $this->repository, $this->branch);
    }

    /**
     * GitHub page listing the commits $branch is missing from $compareTo.
     */
    public function compareUrl(): ?string
    {
        return $this->compareTo !== null
            ? sprintf('https://github.com/%s/compare/%s...%s', $this->repository, $this->branch, $this->compareTo)
            : null;
    }
}
