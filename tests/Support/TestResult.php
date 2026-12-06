<?php

declare(strict_types=1);

namespace Tests\Support;

use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;

final readonly class TestResult
{
    /**
     * @param list<array{topic: string, params: array<string, mixed>, template: string}> $published
     */
    public function __construct(
        public ?Response $response,
        public ?\Throwable $exception,
        public array $published,
        private string $html = '',
    ) {
    }

    public function html(): string
    {
        return $this->html;
    }

    /**
     * @return array<string, string>
     */
    public function snippets(): array
    {
        $payload = $this->response instanceof JsonResponse ? $this->response->getPayload() : null;

        return (array) ($payload->snippets ?? []);
    }

    public function redirectUrl(): ?string
    {
        return $this->response instanceof RedirectResponse ? $this->response->getUrl() : null;
    }

    /**
     * @return list<string> file names only, e.g. played.stream.latte
     */
    public function publishedTemplates(?string $topic = null): array
    {
        return array_values(array_map(
            static fn (array $sent): string => basename($sent['template']),
            array_filter($this->published, static fn (array $sent): bool => null === $topic || $sent['topic'] === $topic),
        ));
    }
}
