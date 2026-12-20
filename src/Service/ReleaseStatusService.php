<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * Report unreleased commits on every version branch of the configured CakePHP core repositories.
 *
 * Each version branch is compared against the latest release tag of its version line:
 *
 * - `N.x` (patch releases) against the highest stable `N.*` tag, or its highest pre-release while `N` has no stable
 *   release yet.
 * - `N.next` (the upcoming minor) against the highest `N.*` tag, pre-releases included.
 * - Configured maintenance branches `N.M.x` against the highest stable `N.M.*` tag.
 *
 * Repositories come from `CoreBranches.repositories`, shared with {@see \App\Service\CoreBranchStatusService}.
 * Tags are taken from the 100 most recent by commit date, so long-unmaintained lines of repositories with many
 * releases may find none. Discovery and comparison take two GitHub GraphQL requests
 * in total, which require `GITHUB_API_TOKEN`.
 */
class ReleaseStatusService
{
    use GithubGraphqlTrait;

    protected const string CACHE_CONFIG = 'default';

    protected const string MAINTENANCE_BRANCH = '/^(\d+)\.(\d+)\.x$/';

    protected const string RELEASE_TAG = '/^v?(\d+)\.(\d+)\.(\d+)(?:-?([0-9A-Za-z][0-9A-Za-z.-]*))?$/';

    /**
     * @param array<int|string, string|array<string, string|null>>|null $repositories Repository names, or repository
     *   names mapped to extra `branch => compareTo|null` pairs; only extra `N.M.x` branches are used here.
     *   Defaults to `CoreBranches.repositories`.
     * @param int|null $cacheDuration Seconds; defaults to `CoreBranches.cacheDuration`.
     */
    public function __construct(
        private readonly GithubApiService $github,
        private ?array $repositories = null,
        private ?int $cacheDuration = null,
    ) {
        $this->repositories ??= (array)Configure::read('CoreBranches.repositories', []);
        $this->cacheDuration ??= (int)Configure::read('CoreBranches.cacheDuration', 300);
    }

    /**
     * @param bool $refresh Bypass the cached snapshot.
     * @return list<\App\Service\RepositoryReleaseStatus> In configured order.
     * @phpstan-impure
     */
    public function statuses(bool $refresh = false): array
    {
        $repositories = $this->normalize((array)$this->repositories);
        if ($repositories === []) {
            return [];
        }
        $key = 'release_status_v2_' . md5(serialize($repositories));
        if (!$refresh) {
            $cached = Cache::read($key, static::CACHE_CONFIG);
            if (is_array($cached)) {
                /** @var list<\App\Service\RepositoryReleaseStatus> $cached */
                return $cached;
            }
        }
        $statuses = $this->fetch($repositories);
        $failed = false;
        foreach ($statuses as $repository) {
            $failed = $failed || $repository->error !== null;
            foreach ($repository->branches as $branch) {
                $failed = $failed || $branch->error !== null;
            }
        }
        // Retry failed lookups sooner than successful ones.
        Cache::pool(static::CACHE_CONFIG)->set($key, $statuses, $failed ? 60 : $this->cacheDuration);

        return $statuses;
    }

    /**
     * @param array<string, array<string, string|null>> $config Extra branches by repository.
     * @return list<\App\Service\RepositoryReleaseStatus>
     */
    protected function fetch(array $config): array
    {
        $repositories = array_keys($config);
        $now = DateTime::now();
        try {
            [$data, $errors] = $this->request($this->discoveryQuery($repositories));
        } catch (RuntimeException | ClientExceptionInterface $exception) {
            return array_map(
                static fn(string $repository): RepositoryReleaseStatus => new RepositoryReleaseStatus($repository, error: $exception->getMessage()),
                $repositories,
            );
        }

        $discovered = [];
        foreach ($repositories as $r => $repository) {
            $repo = $data['r' . $r] ?? null;
            if (!is_array($repo)) {
                $discovered[$r] = ['default' => null, 'refs' => [], 'error' => $errors['r' . $r] ?? 'Repository not found.'];
                continue;
            }
            $tags = $this->tags((array)($repo['tags']['nodes'] ?? []));
            $truncated = (int)($repo['tags']['totalCount'] ?? 0) > count((array)($repo['tags']['nodes'] ?? []));
            $nodes = [];
            $refs = [];
            foreach ((array)($repo['branches']['nodes'] ?? []) as $node) {
                $name = $node['name'] ?? null;
                if (!is_string($name)) {
                    continue;
                }
                $nodes[$name] = $node;
                if (preg_match(static::VERSION_BRANCH, $name, $match)) {
                    $refs[$name] = ['sort' => [(int)$match[1], $match[2] === 'next' ? 1 : 0], 'node' => $node];
                }
            }
            uasort($refs, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);
            foreach (array_keys($config[$repository]) as $name) {
                if (preg_match(static::MAINTENANCE_BRANCH, $name)) {
                    $refs[$name] = ['node' => $nodes[$name] ?? null];
                }
            }
            foreach ($refs as $name => $ref) {
                $refs[$name]['tag'] = $this->latestRelease((string)$name, $tags);
            }
            $discovered[$r] = [
                'default' => is_string($repo['defaultBranchRef']['name'] ?? null) ? $repo['defaultBranchRef']['name'] : null,
                'refs' => $refs,
                'truncated' => $truncated,
                'error' => null,
            ];
        }

        $comparisons = [];
        $compareError = null;
        $query = $this->compareQuery($discovered, $repositories);
        if ($query !== null) {
            try {
                [$comparisons] = $this->request($query);
            } catch (RuntimeException | ClientExceptionInterface $exception) {
                $compareError = $exception->getMessage();
            }
        }

        $result = [];
        foreach ($repositories as $r => $repository) {
            if ($discovered[$r]['error'] !== null) {
                $result[] = new RepositoryReleaseStatus($repository, error: $discovered[$r]['error']);
                continue;
            }
            $branches = [];
            $b = 0;
            foreach ($discovered[$r]['refs'] as $name => $ref) {
                $compare = [];
                $error = null;
                if ($ref['node'] === null) {
                    $error = 'Branch not found.';
                } elseif ($ref['tag'] !== null) {
                    $compare = $comparisons['r' . $r]['b' . $b++]['compare'] ?? null;
                    $error = is_array($compare) ? null : ($compareError ?? sprintf('Could not compare with "%s".', $ref['tag']['name']));
                }
                $commit = is_array($ref['node']['target'] ?? null) ? $ref['node']['target'] : [];
                $branches[] = new BranchReleaseStatus(
                    $repository,
                    (string)$name,
                    $ref['tag']['name'] ?? null,
                    $ref['tag']['date'] ?? null,
                    is_int($compare['aheadBy'] ?? null) ? $compare['aheadBy'] : null,
                    is_int($compare['behindBy'] ?? null) ? $compare['behindBy'] : null,
                    is_string($commit['oid'] ?? null) ? $commit['oid'] : null,
                    is_string($commit['committedDate'] ?? null) ? new DateTime($commit['committedDate']) : null,
                    $error,
                    $now,
                    $ref['tag'] === null && $discovered[$r]['truncated'],
                );
            }
            $result[] = new RepositoryReleaseStatus($repository, $discovered[$r]['default'], $branches);
        }

        return $result;
    }

    /**
     * @param array<mixed> $nodes Tag `ref` nodes of the discovery response.
     * @return list<array{name: string, version: string, major: int, minor: int, stable: bool, date: \Cake\I18n\DateTime|null}>
     */
    protected function tags(array $nodes): array
    {
        $tags = [];
        foreach ($nodes as $node) {
            $name = is_array($node) ? ($node['name'] ?? null) : null;
            if (!is_string($name) || !preg_match(static::RELEASE_TAG, $name, $match)) {
                continue;
            }
            // Annotated tags carry their own date; lightweight tags point straight at a commit.
            $date = $node['target']['tagger']['date'] ?? $node['target']['committedDate'] ?? $node['target']['target']['committedDate'] ?? null;
            $tags[] = [
                'name' => $name,
                'version' => sprintf('%d.%d.%d', $match[1], $match[2], $match[3]) . (($match[4] ?? '') !== '' ? '-' . $match[4] : ''),
                'major' => (int)$match[1],
                'minor' => (int)$match[2],
                'stable' => ($match[4] ?? '') === '',
                'date' => is_string($date) ? new DateTime($date) : null,
            ];
        }

        return $tags;
    }

    /**
     * The release a version branch is measured against, or null when its version line has none yet.
     *
     * @param list<array{name: string, version: string, major: int, minor: int, stable: bool, date: \Cake\I18n\DateTime|null}> $tags
     * @return array{name: string, version: string, major: int, minor: int, stable: bool, date: \Cake\I18n\DateTime|null}|null
     */
    protected function latestRelease(string $branch, array $tags): ?array
    {
        if (preg_match(static::VERSION_BRANCH, $branch, $match)) {
            $line = static fn(array $tag): bool => $tag['major'] === (int)$match[1];
            $preferStable = $match[2] === 'x';
        } elseif (preg_match(static::MAINTENANCE_BRANCH, $branch, $match)) {
            $line = static fn(array $tag): bool => $tag['major'] === (int)$match[1] && $tag['minor'] === (int)$match[2];
            $preferStable = true;
        } else {
            return null;
        }
        $candidates = array_values(array_filter($tags, $line));
        $stable = array_values(array_filter($candidates, static fn(array $tag): bool => $tag['stable']));
        if ($preferStable && $stable !== []) {
            $candidates = $stable;
        }
        usort($candidates, static fn(array $a, array $b): int => version_compare($b['version'], $a['version']));

        return $candidates[0] ?? null;
    }

    /**
     * Every branch with its head commit, and the most recent tags, of every repository.
     *
     * @param list<string> $repositories
     */
    protected function discoveryQuery(array $repositories): string
    {
        $fields = [];
        foreach ($repositories as $r => $repository) {
            [$owner, $name] = explode('/', $repository, 2);
            $fields[] = sprintf(
                'r%d: repository(owner: %s, name: %s) { defaultBranchRef { name } '
                . 'branches: refs(refPrefix: "refs/heads/", first: 100) { nodes { name target { ... on Commit { oid committedDate } } } } '
                . 'tags: refs(refPrefix: "refs/tags/", first: 100, orderBy: {field: TAG_COMMIT_DATE, direction: DESC}) '
                . '{ totalCount nodes { name target { ... on Commit { committedDate } ... on Tag { tagger { date } target { ... on Commit { committedDate } } } } } } }',
                $r,
                $this->string($owner),
                $this->string($name),
            );
        }

        return '{ ' . implode(' ', $fields) . ' }';
    }

    /**
     * One aliased tag-to-branch comparison per branch with a release, or null when none has one.
     *
     * @param array<int, array<string, mixed>> $discovered
     * @param list<string> $repositories
     */
    protected function compareQuery(array $discovered, array $repositories): ?string
    {
        $fields = [];
        foreach ($repositories as $r => $repository) {
            $refs = [];
            $b = 0;
            foreach ($discovered[$r]['refs'] ?? [] as $name => $ref) {
                if ($ref['tag'] === null || $ref['node'] === null) {
                    continue;
                }
                $refs[] = sprintf(
                    'b%d: ref(qualifiedName: %s) { compare(headRef: %s) { aheadBy behindBy } }',
                    $b++,
                    $this->string('refs/tags/' . $ref['tag']['name']),
                    $this->string('refs/heads/' . $name),
                );
            }
            if ($refs !== []) {
                [$owner, $name] = explode('/', $repository, 2);
                $fields[] = sprintf('r%d: repository(owner: %s, name: %s) { %s }', $r, $this->string($owner), $this->string($name), implode(' ', $refs));
            }
        }

        return $fields !== [] ? '{ ' . implode(' ', $fields) . ' }' : null;
    }
}
