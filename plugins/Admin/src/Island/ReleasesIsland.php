<?php
declare(strict_types=1);

namespace Admin\Island;

use App\Service\ReleaseStatusService;
use Interact\Attribute\Action;

/**
 * Unreleased commits on the configured core plugin branches.
 */
class ReleasesIsland extends AdminIsland
{
    protected bool $refresh = false;

    /**
     * Resolving the service performs no remote work during placeholder rendering.
     */
    public function __construct(private readonly ReleaseStatusService $statuses)
    {
    }

    /**
     * Bypass cached snapshots for this render only.
     */
    #[Action]
    public function refresh(): void
    {
        $this->refresh = true;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        return [
            'repositories' => $this->statuses->statuses($this->refresh),
        ];
    }
}
