<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Enum\CiStatus;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use RuntimeException;

/**
 * Report CI and merge-up state of every version branch of the configured CakePHP core repositories.
 *
 * Version branches are major `N.x` and minor `N.next` branches. Each is compared against the branch
 * before it in merge-up order: `4.x → 4.next → 5.x → 5.next → 6.x`. Configuration may add further
 * branches, or override the comparison of a discovered one:
 *
 * ```
 * 'repositories' => [
 *     'cakephp/app',
 *     'cakephp/cakephp' => ['5.3.x' => '5.x', '6.x' => null],
 * ],
 * ```
 *
 * Discovery and comparison take two GitHub GraphQL requests in total, which require `GITHUB_API_TOKEN`.
 */
class CoreBranchStatusService
{
    protected const string CACHE_CONFIG = 'default';

    /**
     * Major `.x` and minor `.next` branches; maintenance branches such as `5.3.x` are excluded.
     */
    protected const string VERSION_BRANCH = '/^(\d+)\.(x|next)$/';

    /**
     * @param array<int|string, string|array<string, string|null>>|null $repositories Repository names, or repository
     *   names mapped to extra `branch => compareTo|null` pairs. Defaults to `CoreBranches.repositories`.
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
     * @return list<\App\Service\CoreRepositoryStatus> In configured order.
     * @phpstan-impure
     */
    public function statuses(bool $refresh = false): array
    {
        $repositories = $this->normalize((array)$this->repositories);
        if ($repositories === []) {
            return [];
        }
        $key = 'core_branches_v2_' . md5(serialize($repositories));
        if (!$refresh) {
            $cached = Cache::read($key, static::CACHE_CONFIG);
            if (is_array($cached)) {
                /** @var list<\App\Service\CoreRepositoryStatus> $cached */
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
     * @param array<int|string, mixed> $config
     * @return array<string, array<string, string|null>> Extra branches by repository.
     */
    protected function normalize(array $config): array
    {
        $repositories = [];
        foreach ($config as $key => $value) {
            [$repository, $extra] = is_int($key) ? [$value, []] : [$key, $value];
            if (!is_string($repository) || !preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repository)) {
                throw new InvalidArgumentException(sprintf('Invalid repository "%s".', print_r($repository, true)));
            }
            if (!is_array($extra)) {
                throw new InvalidArgumentException(sprintf('Extra branches of "%s" must map branch => compareTo.', $repository));
            }
            foreach ($extra as $branch => $compareTo) {
                foreach ([(string)$branch, $compareTo] as $ref) {
                    if ($ref !== null && (!is_string($ref) || !preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*$#', $ref) || str_contains($ref, '..'))) {
                        throw new InvalidArgumentException(sprintf('Invalid branch "%s" in "%s".', print_r($ref, true), $repository));
                    }
                }
            }
            $repositories[$repository] = array_combine(array_map('strval', array_keys($extra)), $extra);
        }

        return $repositories;
    }

    /**
     * @param array<string, array<string, string|null>> $config Extra branches by repository.
     * @return list<\App\Service\CoreRepositoryStatus>
     */
    protected function fetch(array $config): array
    {
        $repositories = array_keys($config);
        $now = DateTime::now();
        try {
            [$data, $errors] = $this->request($this->discoveryQuery($repositories));
        } catch (RuntimeException | ClientExceptionInterface $exception) {
            return array_map(
                static fn(string $repository): CoreRepositoryStatus => new CoreRepositoryStatus($repository, error: $exception->getMessage()),
                $repositories,
            );
        }

        // Discover version branches and pair each with its predecessor in merge-up order.
        $discovered = [];
        foreach ($repositories as $r => $repository) {
            $repo = $data['r' . $r] ?? null;
            if (!is_array($repo)) {
                $discovered[$r] = ['default' => null, 'refs' => [], 'error' => $errors['r' . $r] ?? 'Repository not found.'];
                continue;
            }
            $nodes = [];
            $refs = [];
            foreach ((array)($repo['refs']['nodes'] ?? []) as $node) {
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
            $previous = null;
            foreach ($refs as $name => $ref) {
                $refs[$name]['compareTo'] = $previous;
                $previous = (string)$name;
            }
            // Configured branches override a discovered comparison, or follow the version branches.
            foreach ($config[$repository] as $name => $compareTo) {
                $refs[$name] = ['node' => $nodes[$name] ?? null, 'compareTo' => $compareTo];
            }
            $discovered[$r] = [
                'default' => is_string($repo['defaultBranchRef']['name'] ?? null) ? $repo['defaultBranchRef']['name'] : null,
                'refs' => $refs,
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
                $result[] = new CoreRepositoryStatus($repository, error: $discovered[$r]['error']);
                continue;
            }
            $branches = [];
            $b = 0;
            foreach ($discovered[$r]['refs'] as $name => $ref) {
                $compare = null;
                $error = null;
                if ($ref['node'] === null) {
                    $error = 'Branch not found.';
                } elseif ($ref['compareTo'] !== null) {
                    $compare = $comparisons['r' . $r]['b' . $b++]['compare'] ?? null;
                    $error = is_array($compare) ? null : ($compareError ?? sprintf('Could not compare with "%s".', $ref['compareTo']));
                }
                $branches[] = $this->status($repository, (string)$name, $ref['compareTo'], (array)$ref['node'], (array)$compare, $error, $now);
            }
            $result[] = new CoreRepositoryStatus($repository, $discovered[$r]['default'], $branches);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $node A branch `ref` node of the discovery response.
     * @param array<string, mixed> $compare The `compare` field of the comparison response.
     */
    protected function status(
        string $repository,
        string $branch,
        ?string $compareTo,
        array $node,
        array $compare,
        ?string $error,
        DateTime $checkedAt,
    ): CoreBranchStatus {
        $commit = is_array($node['target'] ?? null) ? $node['target'] : [];

        return new CoreBranchStatus(
            $repository,
            $branch,
            $compareTo,
            match ($commit['statusCheckRollup']['state'] ?? null) {
                'SUCCESS' => CiStatus::Passing,
                'FAILURE', 'ERROR' => CiStatus::Failing,
                'PENDING', 'EXPECTED' => CiStatus::Pending,
                default => CiStatus::Unknown,
            },
            is_string($commit['oid'] ?? null) ? $commit['oid'] : null,
            is_string($commit['committedDate'] ?? null) ? new DateTime($commit['committedDate']) : null,
            // The comparison runs from this branch to `compareTo`, so its directions are mirrored.
            is_int($compare['behindBy'] ?? null) ? $compare['behindBy'] : null,
            is_int($compare['aheadBy'] ?? null) ? $compare['aheadBy'] : null,
            $error,
            $checkedAt,
        );
    }

    /**
     * @return array{array<string, mixed>, array<string, string>} Response data and error messages by top-level alias.
     */
    protected function request(string $query): array
    {
        $response = $this->github->graphql($query);
        $json = $response->getJson();
        if (!$response->isOk() || !is_array($json) || !is_array($json['data'] ?? null)) {
            $message = is_array($json) ? ($json['message'] ?? $json['errors'][0]['message'] ?? null) : null;

            throw new RuntimeException(sprintf(
                'GitHub responded %d: %s',
                $response->getStatusCode(),
                is_string($message) ? $message : $response->getReasonPhrase(),
            ));
        }
        $errors = [];
        foreach ((array)($json['errors'] ?? []) as $error) {
            $alias = $error['path'][0] ?? null;
            if (is_string($alias) && is_string($error['message'] ?? null)) {
                $errors[$alias] ??= $error['message'];
            }
        }

        return [$json['data'], $errors];
    }

    /**
     * Every branch of every repository with its head commit and CI rollup.
     *
     * @param list<string> $repositories
     */
    protected function discoveryQuery(array $repositories): string
    {
        $fields = [];
        foreach ($repositories as $r => $repository) {
            [$owner, $name] = explode('/', $repository, 2);
            $fields[] = sprintf(
                'r%d: repository(owner: %s, name: %s) { defaultBranchRef { name } refs(refPrefix: "refs/heads/", first: 100) '
                . '{ nodes { name target { ... on Commit { oid committedDate statusCheckRollup { state } } } } } }',
                $r,
                $this->string($owner),
                $this->string($name),
            );
        }

        return '{ ' . implode(' ', $fields) . ' }';
    }

    /**
     * One aliased comparison per branch that has a predecessor, or null when none do.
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
                if ($ref['compareTo'] === null || $ref['node'] === null) {
                    continue;
                }
                $refs[] = sprintf(
                    'b%d: ref(qualifiedName: %s) { compare(headRef: %s) { aheadBy behindBy } }',
                    $b++,
                    $this->string('refs/heads/' . $name),
                    $this->string('refs/heads/' . $ref['compareTo']),
                );
            }
            if ($refs !== []) {
                [$owner, $name] = explode('/', $repository, 2);
                $fields[] = sprintf('r%d: repository(owner: %s, name: %s) { %s }', $r, $this->string($owner), $this->string($name), implode(' ', $refs));
            }
        }

        return $fields !== [] ? '{ ' . implode(' ', $fields) . ' }' : null;
    }

    /**
     * GraphQL string literals share JSON's escaping rules.
     */
    protected function string(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
