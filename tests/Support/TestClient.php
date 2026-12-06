<?php

declare(strict_types=1);

namespace Tests\Support;

use Nette\Application\BadRequestException;
use Nette\Application\IPresenterFactory;
use Nette\Application\Request as AppRequest;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;
use Nette\Http\Request;
use Nette\Http\Session;
use Nette\Http\UrlScript;
use Nette\Security\SimpleIdentity;
use Nette\Security\User;

/**
 * a player with their own session cookie: each request runs in a fresh container, like a browser hitting the app
 */
final class TestClient
{
    /**
     * @var array<string, string>
     */
    private array $cookies = [];

    public function __construct(
        public readonly string $userId,
        public readonly string $username,
        private readonly string $presenter = 'Game:RockPaperScissors',
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $post
     */
    public function request(string $action, array $params = [], string $method = 'GET', array $post = [], bool $ajax = false): TestResult
    {
        $httpRequest = new Request(
            new UrlScript('http://localhost/'),
            post: $post,
            cookies: $this->cookies,
            headers: [
                'Sec-Fetch-Site' => 'same-origin',
            ] + ($ajax ? [
                'X-Requested-With' => 'XMLHttpRequest',
            ] : []),
            method: $method,
            remoteAddress: '127.0.0.1',
        );
        session_id(''); // one PHP process for every player: forget the previous player's session id, the cookie decides
        $spy = new SpyBroadcaster();
        $container = TestContainer::create(TestContainer::database(), $httpRequest, $spy);

        $user = $container->getByType(User::class);
        if (! $user->isLoggedIn()) {
            $user->login(
                new SimpleIdentity(
                    $this->userId,
                    ['player'],
                    [
                        'username' => $this->username,
                    ],
                )
            );
        }

        $presenter = $container->getByType(IPresenterFactory::class)->createPresenter($this->presenter);
        \assert($presenter instanceof Presenter);
        $presenter->autoCanonicalize = false;

        $response = $exception = null;
        $html = '';
        try {
            $response = $presenter->run(new AppRequest($this->presenter, $method, $params + [
                'action' => $action,
                'locale' => 'en',
            ], $post));
            if ($response instanceof TextResponse && $response->getSource() instanceof Template) {
                $html = $response->getSource()->renderToString();
            }
        } catch (BadRequestException $e) {
            $exception = $e;
        }

        $session = $container->getByType(Session::class);
        $this->cookies[$session->getName()] = (string) $session->getId();
        $session->close();

        return new TestResult($response, $exception, $spy->sent, $html);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function signal(string $signal, array $params, bool $ajax = true): TestResult
    {
        return $this->request('game', $params + [
            'do' => $signal,
        ], 'POST', ajax: $ajax);
    }
}
