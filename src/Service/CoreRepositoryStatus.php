<?php
declare(strict_types=1);

namespace App\Service;

/**
 * The discovered version branches of one configured core repository.
 */
final readonly class CoreRepositoryStatus
{
    /**
     * @param string $repository Repository in owner/name form.
     * @param list<\App\Service\CoreBranchStatus> $branches In merge-up order, oldest first.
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
    public function isDefault(CoreBranchStatus $status): bool
    {
        return $status->branch === $this->defaultBranch;
    }
}
