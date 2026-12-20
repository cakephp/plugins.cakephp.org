<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Enum\CiStatus;
use App\Service\CoreBranchStatus;
use App\Service\CoreBranchStatusService;
use App\Service\GithubApiService;
use Cake\Cache\Cache;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class CoreBranchStatusServiceTest extends TestCase
{
    /**
     * Snapshots are cached; keep examples independent.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Cache::clear('default');
    }

    /**
     * @param array<string, mixed> $data
     */
    protected static function json(array $data, string $status = 'HTTP/1.1 200 OK'): Response
    {
        return new Response([$status], json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function node(string $name, ?string $state = 'SUCCESS'): array
    {
        return ['name' => $name, 'target' => [
            'oid' => 'sha-' . $name,
            'committedDate' => '2026-12-01T10:00:00Z',
            'statusCheckRollup' => $state !== null ? ['state' => $state] : null,
        ]];
    }

    /**
     * Branches arrive alphabetically from GitHub, which is not merge-up order.
     */
    protected static function discovery(?string $stableState = 'SUCCESS'): Response
    {
        return self::json([
            'data' => [
                'r0' => [
                    'defaultBranchRef' => ['name' => '5.x'],
                    'refs' => ['nodes' => [
                        self::node('10.x'),
                        self::node('4.x'),
                        self::node('5.3.x'),
                        self::node('5.next', 'FAILURE'),
                        self::node('5.x', $stableState),
                        self::node('dependabot/composer/foo'),
                    ]],
                ],
                'r1' => null,
            ],
            'errors' => [
                ['type' => 'NOT_FOUND', 'path' => ['r1'], 'message' => "Could not resolve to a Repository with the name 'cakephp/missing'."],
            ],
        ]);
    }

    /**
     * @param array<string, array{int, int}> $counts Branch alias => [aheadBy, behindBy].
     */
    protected static function comparisons(array $counts): Response
    {
        $refs = [];
        foreach ($counts as $alias => [$aheadBy, $behindBy]) {
            $refs[$alias] = ['compare' => ['aheadBy' => $aheadBy, 'behindBy' => $behindBy]];
        }

        return self::json(['data' => ['r0' => $refs]]);
    }

    /**
     * @param list<\App\Service\CoreBranchStatus> $branches
     * @return array<string, string|null>
     */
    protected static function chain(array $branches): array
    {
        return array_combine(
            array_map(static fn(CoreBranchStatus $status): string => $status->branch, $branches),
            array_map(static fn(CoreBranchStatus $status): ?string => $status->compareTo, $branches),
        );
    }

    public function testVersionBranchesAreDiscoveredAndChained(): void
    {
        $queries = [];
        $github = $this->createMock(GithubApiService::class);
        $github->expects($this->exactly(2))->method('graphql')->willReturnCallback(
            function (string $query) use (&$queries): Response {
                $queries[] = $query;

                return count($queries) === 1 ? self::discovery() : self::comparisons([
                    'b0' => [10, 17],
                    'b1' => [0, 3],
                    'b2' => [5, 600],
                ]);
            },
        );
        [$core, $missing] = new CoreBranchStatusService($github, ['cakephp/cakephp', 'cakephp/missing'])->statuses();

        $this->assertStringContainsString('r0: repository(owner: "cakephp", name: "cakephp") { defaultBranchRef', $queries[0]);
        $this->assertStringContainsString('b0: ref(qualifiedName: "refs/heads/5.x") { compare(headRef: "refs/heads/4.x")', $queries[1]);
        $this->assertStringContainsString('b2: ref(qualifiedName: "refs/heads/10.x") { compare(headRef: "refs/heads/5.next")', $queries[1]);
        $this->assertStringNotContainsString('cakephp/missing', $queries[1]);

        // Numeric merge-up order; maintenance and feature branches are left out.
        $this->assertSame(['4.x' => null, '5.x' => '4.x', '5.next' => '5.x', '10.x' => '5.next'], self::chain($core->branches));
        $this->assertSame('5.x', $core->defaultBranch);
        $this->assertTrue($core->isDefault($core->branches[1]));

        [$oldest, $stable, $next] = $core->branches;
        $this->assertNull($oldest->behind);
        $this->assertSame(CiStatus::Passing, $stable->ci);
        $this->assertSame('sha-5.x', $stable->sha);
        // GitHub compares 5.x → 4.x, so its counts are mirrored.
        $this->assertSame(10, $stable->behind);
        $this->assertSame(17, $stable->ahead);
        $this->assertSame(CiStatus::Failing, $next->ci);
        $this->assertSame([0, 3], [$next->behind, $next->ahead]);

        $this->assertSame([], $missing->branches);
        $this->assertSame("Could not resolve to a Repository with the name 'cakephp/missing'.", $missing->error);
    }

    public function testConfiguredBranchesAddToAndOverrideDiscovery(): void
    {
        $calls = 0;
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willReturnCallback(static function (string $query) use (&$calls): Response {
            if (++$calls === 1) {
                return self::discovery();
            }
            // 5.x override disables its comparison; the missing branch is never compared.
            TestCase::assertStringNotContainsString('"refs/heads/gone"', $query);
            TestCase::assertStringContainsString('b2: ref(qualifiedName: "refs/heads/5.3.x") { compare(headRef: "refs/heads/5.x")', $query);

            return self::comparisons(['b0' => [1, 2], 'b1' => [3, 4], 'b2' => [5, 6]]);
        });
        [$core] = new CoreBranchStatusService($github, [
            'cakephp/cakephp' => ['5.x' => null, '5.3.x' => '5.x', 'gone' => '5.x'],
        ])->statuses();

        $this->assertSame([
            '4.x' => null,
            '5.x' => null,
            '5.next' => '5.x',
            '10.x' => '5.next',
            '5.3.x' => '5.x',
            'gone' => '5.x',
        ], self::chain($core->branches));
        $this->assertSame([5, 6], [$core->branches[4]->behind, $core->branches[4]->ahead]);
        $this->assertSame('Branch not found.', $core->branches[5]->error);
    }

    /**
     * @param string|null $state statusCheckRollup state.
     */
    #[DataProvider('rollupStates')]
    public function testCiRollupMapping(?string $state, CiStatus $expected): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willReturnOnConsecutiveCalls(self::discovery($state), self::comparisons([]));
        [$core] = new CoreBranchStatusService($github, ['cakephp/cakephp'])->statuses();
        $this->assertSame($expected, $core->branches[1]->ci);
    }

    /**
     * @return array<string, array{string|null, \App\Model\Enum\CiStatus}>
     */
    public static function rollupStates(): array
    {
        return [
            'success' => ['SUCCESS', CiStatus::Passing],
            'failure' => ['FAILURE', CiStatus::Failing],
            'error' => ['ERROR', CiStatus::Failing],
            'pending' => ['PENDING', CiStatus::Pending],
            'expected' => ['EXPECTED', CiStatus::Pending],
            'no checks' => [null, CiStatus::Unknown],
        ];
    }

    public function testSnapshotIsCachedUnlessRefreshed(): void
    {
        $github = $this->createMock(GithubApiService::class);
        $github->expects($this->exactly(4))->method('graphql')->willReturnOnConsecutiveCalls(
            self::discovery(),
            self::comparisons(['b0' => [0, 0], 'b1' => [0, 0], 'b2' => [0, 0]]),
            self::discovery(),
            self::comparisons(['b0' => [0, 0], 'b1' => [0, 0], 'b2' => [0, 0]]),
        );
        $service = new CoreBranchStatusService($github, ['cakephp/cakephp']);
        $service->statuses();
        $service->statuses();
        $service->statuses(refresh: true);
    }

    public function testDiscoveryFailureIsReportedPerRepository(): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willThrowException(new RuntimeException('The GitHub GraphQL API requires GITHUB_API_TOKEN.'));
        $result = new CoreBranchStatusService($github, ['cakephp/bake', 'cakephp/app'])->statuses();
        $this->assertCount(2, $result);
        foreach ($result as $repository) {
            $this->assertSame('The GitHub GraphQL API requires GITHUB_API_TOKEN.', $repository->error);
        }
    }

    public function testComparisonFailureKeepsCiStatus(): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willReturnOnConsecutiveCalls(
            self::discovery(),
            self::json(['message' => 'Bad credentials'], 'HTTP/1.1 401 Unauthorized'),
        );
        [$core] = new CoreBranchStatusService($github, ['cakephp/cakephp'])->statuses();
        $this->assertNull($core->branches[0]->error);
        $this->assertSame('GitHub responded 401: Bad credentials', $core->branches[1]->error);
        $this->assertSame(CiStatus::Passing, $core->branches[1]->ci);
    }

    /**
     * @param array<int|string, mixed> $config
     */
    #[DataProvider('invalidConfig')]
    public function testInvalidConfigurationRejected(array $config): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CoreBranchStatusService($this->createStub(GithubApiService::class), $config)->statuses();
    }

    /**
     * @return array<string, array{array<int|string, mixed>}>
     */
    public static function invalidConfig(): array
    {
        return [
            'repository path' => [['cakephp/bake/../x']],
            'branch traversal' => [['cakephp/bake' => ['../../users' => null]]],
            'injected compare' => [['cakephp/bake' => ['3.x' => '3.x") { name } x: ref(qualifiedName: "y']]],
            'extras not a map' => [['cakephp/bake' => '3.x']],
        ];
    }
}
