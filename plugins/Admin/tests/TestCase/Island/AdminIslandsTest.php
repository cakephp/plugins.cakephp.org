<?php
declare(strict_types=1);

namespace Admin\Test\TestCase\Island;

use App\Application;
use App\Model\Enum\CiStatus;
use App\Model\Enum\UserRole;
use App\Model\Table\FeaturedPluginsTable;
use App\Model\Table\PackagesTable;
use App\Model\Table\UsersTable;
use App\Service\BranchReleaseStatus;
use App\Service\CoreBranchStatus;
use App\Service\CoreBranchStatusService;
use App\Service\CoreRepositoryStatus;
use App\Service\ReleaseStatusService;
use App\Service\RepositoryReleaseStatus;
use Authentication\Identity;
use Authorization\Exception\ForbiddenException;
use Authorization\Exception\MissingIdentityException;
use Authorization\Identity as AuthorizedIdentity;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Interact\TestSuite\IslandTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminIslandsTest extends TestCase
{
    use IslandTestTrait;

    protected array $fixtures = ['app.Users', 'app.FeaturedPlugins', 'app.Packages'];

    /**
     * Supply a fresh identity, preserving the session when deriving an update request.
     */
    protected function adminRequest(?int $id = 1, ?ServerRequest $request = null): ServerRequest
    {
        $request ??= new ServerRequest(['url' => '/admin/users']);
        $authorization = $request->getAttribute('authorization') ?? new Application(CONFIG)->getAuthorizationService($request);
        $identity = $id !== null ? new AuthorizedIdentity($authorization, new Identity($this->fetchTable(UsersTable::class)->get($id))) : null;

        return $request->withAttribute('authorization', $authorization)->withAttribute('identity', $identity);
    }

    /**
     * Search, confirm and persist both access fields through real island updates.
     */
    public function testUserManagement(): void
    {
        $island = $this->testIsland('Admin.Users', request: $this->adminRequest());
        $island->set('search', 'member')->assertSee('member@example.com')->assertDontSee('suspended@example.com')
            ->call('edit', 2)->fill([
                'role' => 'admin',
                'active' => false,
            ])->call('confirm')->assertSet('confirming', true)
            ->call('save')->assertSee('User access updated.');
        $user = $this->fetchTable(UsersTable::class)->get(2);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertFalse($user->is_active);
    }

    /**
     * Hiding self-edit controls is backed by server-side enforcement.
     */
    public function testSelfEditRejected(): void
    {
        $this->testIsland('Admin.Users', request: $this->adminRequest())->call('edit', 1)
            ->fill(['role' => 'user'])->call('confirm')->call('save')->assertHasErrors(['_form']);
        $this->assertSame(UserRole::Admin, $this->fetchTable(UsersTable::class)->get(1)->role);
    }

    /**
     * Browser state remains scalar and invalid role values cannot reach the service.
     */
    public function testInvalidRoleRejected(): void
    {
        $this->testIsland('Admin.Users', request: $this->adminRequest())->call('edit', 2)
            ->set('role', 'owner')->call('confirm')->call('save')->assertHasErrors(['role']);
        $this->assertSame(UserRole::User, $this->fetchTable(UsersTable::class)->get(2)->role);
    }

    /**
     * Signed island updates recheck current admin access.
     *
     * @param array<string, mixed> $access Updated access fields.
     */
    #[DataProvider('revokedAccess')]
    public function testRevokedSnapshotDenied(array $access): void
    {
        $request = $this->adminRequest();
        $island = $this->testIsland('Admin.FeaturedPlugins', request: $request);
        $this->fetchTable(UsersTable::class)->updateAll($access, ['id' => 1]);
        $this->expectException(ForbiddenException::class);
        $island->withRequest($this->adminRequest(request: $request))->call('create');
    }

    /**
     * The independently mounted editor checks access on its own updates too.
     *
     * @param array<string, mixed> $access Updated access fields.
     */
    #[DataProvider('revokedAccess')]
    public function testRevokedEditorSnapshotDenied(array $access): void
    {
        $request = $this->adminRequest();
        $island = $this->testIsland('Admin.FeaturedPluginEditor', ['entryId' => 1], request: $request);
        $this->fetchTable(UsersTable::class)->updateAll($access, ['id' => 1]);
        $this->expectException(ForbiddenException::class);
        $island->withRequest($this->adminRequest(request: $request))->set('draft.title', 'Unauthorized change')->call('save');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function revokedAccess(): array
    {
        return [
            'role revoked' => [['role' => UserRole::User]],
            'account suspended' => [['is_active' => false]],
        ];
    }

    /**
     * Guessing a plugin island name never grants access to guests.
     */
    public function testGuestCannotMount(): void
    {
        $this->expectException(MissingIdentityException::class);
        $this->testIsland('Admin.Users', request: $this->adminRequest(null));
    }

    /**
     * Add, validate, disable and remove entries without package mutation.
     */
    public function testFeaturedManagement(): void
    {
        $table = $this->fetchTable(FeaturedPluginsTable::class);
        $request = $this->adminRequest();
        $editor = $this->testIsland('Admin.FeaturedPluginEditor', request: $request);
        $editor->set('packageSearch', 'package-01')->assertSee('vendor/package-01')->call('selectPackage', 2)
            ->fill([
                'draft.title' => 'Our pick',
                'draft.description' => 'Editorial description',
                'draft.logo' => 'javascript:alert(1)',
            ])->call('save')->assertHasErrors(['logo']);
        $editor->set('draft.logo', '/img/pick.svg')->call('save')->assertDispatched('featured-plugin-saved');
        $entry = $table->find()->where(['package' => 'vendor/package-01'])->firstOrFail();
        $this->assertSame('Our pick', $entry->title);
        $this->testIsland('Admin.FeaturedPluginEditor', ['entryId' => $entry->id], request: $request)
            ->set('draft.enabled', false)->call('save')->assertDispatched('featured-plugin-saved');
        $this->assertFalse($table->get($entry->id)->enabled);
        $island = $this->testIsland('Admin.FeaturedPlugins', request: $request);
        $island->call('confirmRemoval', $entry->id)->assertSee('Confirm removal')->call('remove');
        $this->assertFalse($table->exists(['id' => $entry->id]));
    }

    /**
     * Existing featured packages cannot be added twice.
     */
    public function testDuplicateFeaturedEntry(): void
    {
        $this->testIsland('Admin.FeaturedPluginEditor', request: $this->adminRequest())
            ->call('selectPackage', 1)->call('save')->assertHasErrors(['package']);
    }

    /**
     * Whole-form drafts still use ORM validation and cannot change the selection.
     */
    public function testFeaturedDraftValidationAndFieldRestrictions(): void
    {
        $editor = $this->testIsland('Admin.FeaturedPluginEditor', ['entryId' => 1], request: $this->adminRequest());
        $editor->fill([
            'draft.logo' => ['invalid'],
            'draft.title' => ['invalid'],
        ])->call('save')->assertHasErrors(['logo', 'title']);
        $editor->fill([
            'draft.logo' => '',
            'draft.title' => 'Editorial title',
            'draft.package' => 'cakedc/users',
            'draft.id' => 2,
        ])->call('save')->assertDispatched('featured-plugin-saved');
        $table = $this->fetchTable(FeaturedPluginsTable::class);
        $this->assertSame('markstory/asset_compress', $table->get(1)->package);
        $this->assertSame('Editorial title', $table->get(1)->title);
        $this->assertNull($table->get(2)->title);
    }

    /**
     * Associated catalogue counts sort numerically through the native paginator.
     */
    public function testFeaturedCountSorting(): void
    {
        $island = $this->testIsland('Admin.FeaturedPlugins', request: $this->adminRequest());
        $island->fill([
            'paging.sort' => 'stars',
            'paging.direction' => 'asc',
        ]);
        preg_match_all('/data-featured-id="(\d+)"/', $island->result()->html, $matches);
        $this->assertSame(['3', '1', '2'], $matches[1]);
        $island->fill([
            'paging.sort' => 'downloads',
            'paging.direction' => 'desc',
        ]);
        preg_match_all('/data-featured-id="(\d+)"/', $island->result()->html, $matches);
        $this->assertSame(['3', '2', '1'], $matches[1]);
    }

    /**
     * Curation remains editable after catalogue deletion.
     */
    public function testUnavailableEntry(): void
    {
        $table = $this->fetchTable(FeaturedPluginsTable::class);
        $request = $this->adminRequest();
        $this->fetchTable(PackagesTable::class)->deleteAll(['package' => 'markstory/asset_compress']);
        $this->testIsland('Admin.FeaturedPlugins', request: $request)->set('status', 'unavailable')
            ->assertSee('markstory/asset_compress')->assertDontSee('cakedc/users');
        $this->testIsland('Admin.FeaturedPluginEditor', ['entryId' => 1], request: $request)
            ->set('draft.enabled', false)->call('save')->assertDispatched('featured-plugin-saved');
        $this->assertFalse($table->get(1)->enabled);
    }

    /**
     * Branch snapshots render per repository and refresh bypasses the cache.
     */
    public function testCoreBranches(): void
    {
        $service = $this->createMock(CoreBranchStatusService::class);
        $service->expects($this->exactly(2))->method('statuses')->willReturnCallback(static fn(bool $refresh): array => [
            new CoreRepositoryStatus('cakephp/debug_kit', '5.x', [
                new CoreBranchStatus('cakephp/debug_kit', '5.x', null, CiStatus::Passing, 'aaaaaaa1'),
                new CoreBranchStatus('cakephp/debug_kit', '6.x', '5.next', CiStatus::Failing, 'bbbbbbb2', ahead: 3, behind: $refresh ? 11 : 4),
            ]),
            new CoreRepositoryStatus('cakephp/bake', '3.x', [
                new CoreBranchStatus('cakephp/bake', '4.x', '3.x', error: 'Could not compare with "3.x".'),
            ]),
            new CoreRepositoryStatus('cakephp/gone', error: 'Repository not found.'),
        ]);
        $this->mockService(CoreBranchStatusService::class, static fn(): CoreBranchStatusService => $service);
        $island = $this->testIsland('Admin.CoreBranches', request: $this->adminRequest())
            ->assertSee('cakephp/debug_kit')->assertSee('Failing')->assertSee('Passing')
            ->assertSee('https://github.com/cakephp/debug_kit/compare/6.x...5.next')
            ->assertSee('Could not compare with "3.x".')->assertSee('Repository not found.')->assertSee('default');
        $this->assertMatchesRegularExpression('#>4</a>#', $island->result()->html);
        $html = $island->call('refresh')->result()->html;
        $this->assertMatchesRegularExpression('#>11</a>#', $html);
        $this->assertStringContainsString('aria-label="11 behind and 3 ahead of 5.next"', $html);
        $this->assertStringContainsString('style="width: 100%"', $html);
        $this->assertStringContainsString('style="width: 55.8%"', $html);
    }

    /**
     * Branch status is admin-only like the rest of the backend.
     */
    public function testCoreBranchesRequireAdmin(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->testIsland('Admin.CoreBranches', request: $this->adminRequest(2));
    }

    /**
     * Unreleased commits link to the GitHub comparison and refresh bypasses the cache.
     */
    public function testReleases(): void
    {
        $service = $this->createMock(ReleaseStatusService::class);
        $service->expects($this->exactly(2))->method('statuses')->willReturnCallback(static fn(bool $refresh): array => [
            new RepositoryReleaseStatus('cakephp/debug_kit', '5.x', [
                new BranchReleaseStatus('cakephp/debug_kit', '5.x', '5.2.4', unreleased: 0, notMerged: 0, sha: 'aaaaaaa1'),
                new BranchReleaseStatus('cakephp/debug_kit', '5.next', '5.2.4', unreleased: $refresh ? 43 : 7, notMerged: 2),
                new BranchReleaseStatus('cakephp/debug_kit', '6.x'),
            ]),
            new RepositoryReleaseStatus('cakephp/cakephp', '5.x', [
                new BranchReleaseStatus('cakephp/cakephp', '3.x', olderTagsSkipped: true),
                new BranchReleaseStatus('cakephp/cakephp', '5.x', '5.4.5', error: 'Could not compare with "5.4.5".'),
            ]),
            new RepositoryReleaseStatus('cakephp/gone', error: 'Repository not found.'),
        ]);
        $this->mockService(ReleaseStatusService::class, static fn(): ReleaseStatusService => $service);
        $island = $this->testIsland('Admin.Releases', request: $this->adminRequest())
            ->assertSee('cakephp/debug_kit')->assertSee('Released')->assertSee('7 commits')->assertSee('No release yet')
            ->assertSee('None among recent tags')->assertSee('5.2.4 has 2 commits not on this branch')
            ->assertSee('https://github.com/cakephp/debug_kit/compare/5.2.4...5.next')
            ->assertSee('https://github.com/cakephp/debug_kit/releases/tag/5.2.4')
            ->assertSee('Could not compare with "5.4.5".')->assertSee('Repository not found.')
            ->assertSee('1 branch has unreleased commits.');
        $html = $island->call('refresh')->result()->html;
        $this->assertStringContainsString('43 unreleased commits', $html);
    }

    /**
     * Release status is admin-only like the rest of the backend.
     */
    public function testReleasesRequireAdmin(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->testIsland('Admin.Releases', request: $this->adminRequest(2));
    }
}
