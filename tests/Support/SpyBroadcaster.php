<?php

declare(strict_types=1);

namespace Tests\Support;

use Raneomik\NetteMercure\BroadcasterInterface;
use Symfony\Component\Mercure\HubInterface;

/**
 * records what Messenger publishes instead of sending it to the hub
 */
final class SpyBroadcaster implements BroadcasterInterface
{
    /**
     * @var list<array{topic: string, params: array<string, mixed>, template: string}>
     */
    public array $sent = [];

    public function broadcasterHub(): HubInterface
    {
        throw new \LogicException('no hub in tests');
    }

    public function broadcasterUrl(): string
    {
        return 'http://localhost/.well-known/mercure';
    }

    public function broadcastOptions(): array
    {
        return [];
    }

    public function broadcast(array|string $topics, array|object|string $data, array $options = [], ?string $template = null): string
    {
        foreach ((array) $topics as $topic) {
            $this->sent[] = [
                'topic' => $topic,
                'params' => (array) $data,
                'template' => (string) $template,
            ];
        }

        return '';
    }
}
