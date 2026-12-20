<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BranchReleaseStatus;
use App\Service\GithubApiService;
use App\Service\ReleaseStatusService;
use Cake\Cache\Cache;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;
use RuntimeException;

class ReleaseStatusServiceTest extends TestCase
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
    protected static function branch(string $name): array
    {
        return ['name' => $name, 'target' => ['oid' => 'sha-' . $name, 'committedDate' => '2026-12-01T10:00:00Z']];
    }

    /**
     * Lightweight tags point at a commit, annotated ones at a tag object.
     *
     * @return array<string, mixed>
     */
    protected static function tag(string $name, bool $annotated = false): array
    {
        return ['name' => $name, 'target' => $annotated
            ? ['tagger' => ['date' => '2026-11-02T08:00:00Z'], 'target' => ['committedDate' => '2026-11-01T08:00:00Z']]
            : ['committedDate' => '2026-10-01T08:00:00Z']];
    }

    /**
     * @param list<array<string, mixed>> $tags
     */
    protected static function discovery(array $tags, ?int $totalTags = null): Response
    {
        return self::json([
            'data' => [
                'r0' => [
                    'defaultBranchRef' => ['name' => '5.x'],
                    'branches' => ['nodes' => [
                        self::branch('4.x'),
                        self::branch('5.3.x'),
                        self::branch('5.next'),
                        self::branch('5.x'),
                        self::branch('6.x'),
                        self::branch('feature/foo'),
                    ]],
                    'tags' => ['totalCount' => $totalTags ?? count($tags), 'nodes' => $tags],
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
     * @param list<\App\Service\BranchReleaseStatus> $branches
     * @return array<string, string|null>
     */
    protected static function tags(array $branches): array
    {
        return array_combine(
            array_map(static fn(BranchReleaseStatus $status): string => $status->branch, $branches),
            array_map(static fn(BranchReleaseStatus $status): ?string => $status->tag, $branches),
        );
    }

    public function testBranchesAreComparedWithTheLatestReleaseOfTheirLine(): void
    {
        $queries = [];
        $github = $this->createMock(GithubApiService::class);
        $github->expects($this->exactly(2))->method('graphql')->willReturnCallback(
            function (string $query) use (&$queries): Response {
                $queries[] = $query;

                return count($queries) === 1
                    ? self::discovery([
                        self::tag('5.4.0-RC1', annotated: true),
                        self::tag('5.3.9'),
                        self::tag('v5.3.10'),
                        self::tag('4.6.7'),
                        self::tag('5.2.0'),
                        self::tag('nightly'),
                    ])
                    : self::comparisons(['b0' => [5, 0], 'b1' => [0, 0], 'b2' => [42, 3], 'b3' => [2, 0]]);
            },
        );
        [$core, $missing] = new ReleaseStatusService($github, [
            'cakephp/cakephp' => ['5.3.x' => '5.x', '5.2.x' => '5.x', 'feature/foo' => '5.x'],
            'cakephp/missing',
        ])->statuses();

        $this->assertStringContainsString('tags: refs(refPrefix: "refs/tags/", first: 100, orderBy: {field: TAG_COMMIT_DATE, direction: DESC})', $queries[0]);
        $this->assertStringContainsString('b0: ref(qualifiedName: "refs/tags/4.6.7") { compare(headRef: "refs/heads/4.x")', $queries[1]);
        $this->assertStringContainsString('b2: ref(qualifiedName: "refs/tags/5.4.0-RC1") { compare(headRef: "refs/heads/5.next")', $queries[1]);
        $this->assertStringNotContainsString('6.x', $queries[1]);
        $this->assertStringNotContainsString('cakephp/missing', $queries[1]);

        // Stable releases win on .x, pre-releases count on .next; only maintenance extras are added.
        $this->assertSame([
            '4.x' => '4.6.7',
            '5.x' => 'v5.3.10',
            '5.next' => '5.4.0-RC1',
            '6.x' => null,
            '5.3.x' => 'v5.3.10',
            '5.2.x' => '5.2.0',
        ], self::tags($core->branches));
        [, $stable, $next, $major, , $gone] = $core->branches;
        $this->assertFalse($stable->hasUnreleased());
        $this->assertSame(0, $stable->unreleased);
        $this->assertSame('sha-5.x', $stable->sha);
        $this->assertSame('https://github.com/cakephp/cakephp/compare/v5.3.10...5.x', $stable->compareUrl());
        $this->assertSame([42, 3], [$next->unreleased, $next->notMerged]);
        $this->assertSame('2026-11-02', $next->releasedAt?->format('Y-m-d'));
        $this->assertNull($major->unreleased);
        $this->assertNull($major->error);
        $this->assertFalse($major->olderTagsSkipped);
        $this->assertSame('Branch not found.', $gone->error);
        $this->assertSame(49, $core->unreleased());
        $this->assertTrue($core->isDefault($stable));

        $this->assertSame("Could not resolve to a Repository with the name 'cakephp/missing'.", $missing->error);
    }

    public function testLineWithoutTagIsFlaggedWhenOlderTagsWereNotFetched(): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willReturnOnConsecutiveCalls(
            self::discovery([self::tag('5.3.9')], totalTags: 500),
            self::comparisons(['b0' => [1, 0], 'b1' => [1, 0]]),
        );
        [$core] = new ReleaseStatusService($github, ['cakephp/cakephp'])->statuses();
        $this->assertNull($core->branches[0]->tag);
        $this->assertTrue($core->branches[0]->olderTagsSkipped);
        $this->assertFalse($core->branches[1]->olderTagsSkipped);
    }

    public function testSnapshotIsCachedUnlessRefreshed(): void
    {
        $github = $this->createMock(GithubApiService::class);
        $github->expects($this->exactly(4))->method('graphql')->willReturnOnConsecutiveCalls(
            self::discovery([self::tag('5.3.9')]),
            self::comparisons(['b0' => [0, 0], 'b1' => [0, 0]]),
            self::discovery([self::tag('5.3.9')]),
            self::comparisons(['b0' => [0, 0], 'b1' => [0, 0]]),
        );
        $service = new ReleaseStatusService($github, ['cakephp/cakephp']);
        $service->statuses();
        $service->statuses();
        $service->statuses(refresh: true);
    }

    public function testDiscoveryFailureIsReportedPerRepository(): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willThrowException(new RuntimeException('The GitHub GraphQL API requires GITHUB_API_TOKEN.'));
        $result = new ReleaseStatusService($github, ['cakephp/bake', 'cakephp/app'])->statuses();
        $this->assertCount(2, $result);
        foreach ($result as $repository) {
            $this->assertSame('The GitHub GraphQL API requires GITHUB_API_TOKEN.', $repository->error);
        }
    }

    public function testComparisonFailureKeepsTheRelease(): void
    {
        $github = $this->createStub(GithubApiService::class);
        $github->method('graphql')->willReturnOnConsecutiveCalls(
            self::discovery([self::tag('5.3.9')]),
            self::json(['message' => 'Bad credentials'], 'HTTP/1.1 401 Unauthorized'),
        );
        [$core] = new ReleaseStatusService($github, ['cakephp/cakephp'])->statuses();
        $this->assertNull($core->branches[0]->error);
        $this->assertSame('GitHub responded 401: Bad credentials', $core->branches[1]->error);
        $this->assertSame('5.3.9', $core->branches[1]->tag);
        $this->assertNull($core->branches[1]->unreleased);
    }
}
