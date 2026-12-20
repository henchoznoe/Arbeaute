<?php

declare(strict_types=1);

namespace Arbeaute\Catalog;

use RuntimeException;

/**
 * `workflow_dispatch` du workflow de CI sur `main` : le même chemin qu'un
 * push, tests compris, puis le déploiement SSH. Le jeton est un jeton
 * « fine-grained » limité à ce dépôt et à « Actions: write ».
 */
final readonly class GithubDispatcher implements WorkflowDispatcher
{
    public function __construct(
        private string $token,
        private string $repository,
        private string $workflow = 'ci.yml',
        private string $ref = 'main',
    ) {
    }

    public function dispatch(): void
    {
        $url = sprintf('https://api.github.com/repos/%s/actions/workflows/%s/dispatches', $this->repository, rawurlencode($this->workflow));
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", [
                'Accept: application/vnd.github+json',
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
                'User-Agent: arbeaute-publication',
                'X-GitHub-Api-Version: 2022-11-28',
            ]),
            'content' => json_encode(['ref' => $this->ref], JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'timeout' => 15,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = self::status(http_get_last_response_headers() ?? []);
        if ($status !== 204) {
            throw new RuntimeException(sprintf('GitHub a répondu %s : %s', $status ?? 'sans réponse', mb_substr(is_string($body) ? $body : '', 0, 200)));
        }
    }

    /** @param list<string> $headers */
    private static function status(array $headers): ?int
    {
        foreach (array_reverse($headers) as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }
}
