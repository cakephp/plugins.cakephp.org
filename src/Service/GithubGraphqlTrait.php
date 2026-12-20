<?php
declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use RuntimeException;

/**
 * Shared configuration parsing and GraphQL plumbing of the core repository reports.
 *
 * The using class provides `$this->github`.
 */
trait GithubGraphqlTrait
{
    /**
     * Major `.x` and minor `.next` branches; maintenance branches such as `5.3.x` are excluded.
     */
    protected const string VERSION_BRANCH = '/^(\d+)\.(x|next)$/';

    /**
     * @param array<int|string, mixed> $config Repository names, or repository names mapped to `branch => compareTo|null`.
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
            $repositories[$repository] = array_combine(array_map(strval(...), array_keys($extra)), $extra);
        }

        return $repositories;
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
     * GraphQL string literals share JSON's escaping rules.
     */
    protected function string(string $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
