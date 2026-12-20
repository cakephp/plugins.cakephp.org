<?php
declare(strict_types=1);

namespace Admin\Island;

use App\Model\Enum\UserRole;
use App\Model\Enum\UserStatus;
use App\Model\Table\UsersTable;
use App\Service\UserAccessService;
use Cake\Datasource\Paging\SortField;
use Cake\Http\Exception\BadRequestException;
use DomainException;
use Interact\Attribute\Action;
use Interact\Attribute\Pagination;
use Interact\Attribute\State;
use Interact\Pagination\PaginationState;
use Interact\UpdatedPaths;

class UsersIsland extends AdminIsland
{
    #[State(writable: true, url: true)]
    public string $search = '';

    #[State(writable: true, url: true)]
    public string $roleFilter = '';

    #[State(writable: true, url: true)]
    public string $status = '';

    #[Pagination(
        settings: [
            'limit' => 20,
            'order' => [
                'Users.username' => 'asc',
                'Users.id' => 'asc',
            ],
            'sortableFields' => [
                'username' => 'Users.username',
                'email' => 'Users.email',
                'role' => 'Users.role',
                // Alphabetical status order puts Active (true) before Suspended (false).
                'status' => new SortField('Users.is_active', SortField::DESC),
                'created' => 'Users.created',
            ],
        ],
        url: [
            'page' => 'page',
            'sort' => 'sort',
            'direction' => 'direction',
        ],
        defaults: [
            'sort' => 'username',
            'direction' => 'asc',
        ],
    )]
    public PaginationState $paging;

    #[State]
    public ?int $editingId = null;

    #[State(writable: true)]
    public string $role = UserRole::User->value;

    #[State(writable: true)]
    public bool $active = true;

    #[State]
    public bool $confirming = false;

    #[State]
    public string $message = '';

    /**
     * Filters start at page one; all list queries remain server-side.
     */
    public function updated(UpdatedPaths $paths): void
    {
        if ($paths->has('search') || $paths->has('roleFilter') || $paths->has('status')) {
            $this->paging->page = 1;
        }
        if ($paths->has('role') || $paths->has('active')) {
            $this->confirming = false;
        }
    }

    /**
     * Load a fresh account into a small editable access draft.
     */
    #[Action]
    public function edit(int $id): void
    {
        $user = $this->fetchTable(UsersTable::class)->get($id);
        $this->editingId = $id;
        $this->role = $user->role->value;
        $this->active = $user->is_active;
        $this->confirming = false;
        $this->message = '';
    }

    /**
     * Require a separate confirmation before committing access changes.
     */
    #[Action]
    public function confirm(): void
    {
        if ($this->editingId !== null) {
            $this->confirming = true;
        }
    }

    /**
     * Revalidate target and actor inside the shared transactional service.
     */
    #[Action]
    public function save(): void
    {
        if ($this->editingId === null || !$this->confirming) {
            throw new BadRequestException('Confirm the access change first.');
        }
        $role = UserRole::tryFrom($this->role);
        if ($role === null) {
            $this->setErrors(['role' => ['Choose a valid user role.']]);

            return;
        }
        try {
            new UserAccessService($this->fetchTable(UsersTable::class))->update(
                $this->editingId,
                $role,
                $this->active,
                (int)$this->getRequest()->getAttribute('identity')->getIdentifier(),
            );
        } catch (DomainException $exception) {
            $this->setErrors(['_form' => [$exception->getMessage()]]);

            return;
        }
        $this->cancel();
        $this->message = 'User access updated.';
    }

    /**
     * Discard the open access editor.
     */
    #[Action]
    public function cancel(): void
    {
        $this->editingId = null;
        $this->confirming = false;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        $roleFilter = UserRole::tryFrom($this->roleFilter);
        $status = UserStatus::tryFrom($this->status);
        if (mb_strlen($this->search) > 100 || ($this->roleFilter !== '' && $roleFilter === null) || ($this->status !== '' && $status === null)) {
            throw new BadRequestException('Invalid user filters.');
        }
        $table = $this->fetchTable(UsersTable::class);
        $query = $table->find('adminListing', search: $this->search, role: $roleFilter, status: $status);

        return [
            'users' => $this->paginate($query),
            'editingUser' => $this->editingId !== null ? $table->get($this->editingId) : null,
            'actorId' => (int)$this->getRequest()->getAttribute('identity')->getIdentifier(),
        ];
    }
}
