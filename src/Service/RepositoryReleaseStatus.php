<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The version branches of one configured core repository and their latest releases.
 */
final readonly class RepositoryReleaseStatus
{
    /**
     * @param string $repository Repository in owner/name form.
     * @param list<\App\Service\BranchReleaseStatus> $branches In merge-up order, oldest first.
     * @param string|null $error Why the repository could not be read, if it could not.
     */
    public function __construct(
        public string $repository,
        public ?string $defaultBranch = null,
        public array $branches = [],
        public ?string $error = null,
    ) {
    }

    /**
     * GitHub's default branch is the current stable line.
     */
    public function isDefault(BranchReleaseStatus $status): bool
    {
        return $status->branch === $this->defaultBranch;
    }

    /**
     * Commits waiting for a release across all branches.
     */
    public function unreleased(): int
    {
        return array_sum(array_map(static fn(BranchReleaseStatus $status): int => max(0, (int)$status->unreleased), $this->branches));
    }
}
