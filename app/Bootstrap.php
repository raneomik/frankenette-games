<?php

declare(strict_types=1);

namespace App;

use App\Core\Runner\RunnerType;
use App\Core\Tracy\StderrLogger;
use Nette\Application\Application;
use Nette\Bootstrap\Configurator;
use Nette\DI\Container;
use Nette\Http\Helpers;
use Nette\Utils\FileSystem;
use Raneomik\NetteFrankenphp\ApplicationBootstrap;
use Tracy;

final readonly class Bootstrap implements ApplicationBootstrap
{
    private string $rootDir;

    private bool $isDebug;

    public function __construct(
        private Configurator $configurator = new Configurator(),
    ) {
        $this->rootDir = dirname(__DIR__);

        Tracy\Debugger::setLogger(new StderrLogger(Tracy\Debugger::getLogger()));
    }

    public function isDebug(): bool
    {
        return $this->isDebug ??= (bool) getenv('NETTE_DEBUG');
    }

    public function prepare(): void
    {
        $this->initializeEnvironment();
        $this->setupContainer();
    }

    public function createContainer(): Container
    {
        $this->applyMountPrefix();

        return $this->configurator->createContainer();
    }

    /**
     * The app is reachable on its own domain AND under a path of another site (APP_MOUNT_PREFIX, e.g. "/games"):
     * the edge proxy strips that path (Caddy handle_path) and announces it in X-Forwarded-Prefix. Put back here,
     * per request, before Nette reads the URL: links, assets, the Mercure hub, the PWA routes and the cookies
     * then get it (basePath /games/); a request without the header, on the own domain, stays at the root.
     * Trusted only from a TRUSTED_PROXIES address and for that exact value: a client cannot pick a prefix
     * (the own domain's route also deletes the header).
     */
    private function applyMountPrefix(): void
    {
        $prefix = $this->mountPrefix();
        $this->configurator->addDynamicParameters([
            'cookiePath' => $prefix . '/',
        ]);

        if ('' === $prefix) {
            return;
        }

        $_SERVER['REQUEST_URI'] = $prefix . ($_SERVER['REQUEST_URI'] ?? '/');
        // Nette\Http\RequestFactory takes the basePath from the script's directory
        $_SERVER['SCRIPT_NAME'] = $prefix . '/index.php';
    }

    private function mountPrefix(): string
    {
        $prefix = rtrim((string) getenv('APP_MOUNT_PREFIX'), '/');
        $sent = rtrim((string) ($_SERVER['HTTP_X_FORWARDED_PREFIX'] ?? ''), '/');
        if ('' === $prefix || $sent !== $prefix) {
            return '';
        }

        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        foreach ($this->listFromEnv('TRUSTED_PROXIES') as $proxy) {
            if (Helpers::ipMatch($remote, $proxy)) {
                return $prefix;
            }
        }

        return '';
    }

    /**
     * @return array{mercureIss: ?string, mercureAud: ?string}
     */
    private function mercureClaims(string $issuer): array
    {
        $issuer = rtrim($issuer, '/');

        // null: nette-mercure derives them from the hub URL (dev, no MERCURE_ISSUER)
        return [
            'mercureIss' => '' === $issuer ? null : $issuer,
            'mercureAud' => '' === $issuer ? null : $issuer . '/.well-known/mercure',
        ];
    }

    public function initializeEnvironment(): void
    {
        FileSystem::createDir($this->rootDir . '/var/temp/sessions');
        FileSystem::createDir($this->rootDir . '/var/data');
        FileSystem::createDir($this->rootDir . '/var/log');

        $this->configurator
            ->setDebugMode($this->isDebug())
            ->setTempDirectory($this->rootDir . '/var/temp')
            ->addStaticParameters([
                'appDir' => __DIR__,
                'rootDir' => $this->rootDir,
                'dataDir' => $this->rootDir . '/var/data',
            ])

            ->enableTracy($this->rootDir . '/var/log')
        ;

        $this->configurator->createRobotLoader()
            ->addDirectory(__DIR__)
            ->register();
    }

    private function setupContainer(): void
    {
        $configDir = $this->rootDir . '/config';

        $this->configurator
            ->addConfig($configDir . '/common.neon')
            ->addConfig($configDir . '/services.neon');

        // require-dev packages are configured there; absent with composer install --no-dev (prod image)
        if ($this->devPackagesInstalled()) {
            $this->configurator->addConfig($configDir . '/dev.neon');
        }

        $this->configurator
            ->addDynamicParameters([
                'runner' => RunnerType::from(getenv('APP_RUNNER') ?: 'nette'),
                // same secret as the one verifying JWTs on the hub side (Caddyfile)
                'mercureJwtSecret' => (string) getenv('MERCURE_JWT_SECRET'),
                // e.g. "172.16.0.0/12": reverse proxy network, for an https:// baseUrl
                'trustedProxies' => $this->listFromEnv('TRUSTED_PROXIES'),
                // cookie path, set per request (applyMountPrefix): under another site's path, the session and
                // locale cookies must not collide with that site's own (same names, same origin)
                'cookiePath' => '/',
                // e.g. https://minigames.raneomik.fr: the reference address for canonical, hreflang, og:url and
                // the sitemap when the app is reachable at two addresses (APP_MOUNT_PREFIX); empty = the current one
                'canonicalUrl' => (string) getenv('CANONICAL_URL'),
                // the only issuer the hub accepts (Caddyfile "issuer"): the JWT claims are pinned to it, else they
                // follow the hub URL of the request, which under APP_MOUNT_PREFIX is another site's host (rejected)
                ...$this->mercureClaims((string) getenv('MERCURE_ISSUER')),
                // Web Push (pwa: push, config/common.neon), off while empty: generate a pair with
                // php -r 'require "vendor/autoload.php"; print_r(Minishlink\WebPush\VAPID::createVapidKeys());'
                'vapidPublicKey' => (string) getenv('VAPID_PUBLIC_KEY'),
                'vapidPrivateKey' => (string) getenv('VAPID_PRIVATE_KEY'),
                // IndexNow (Bing, Seznam, Yandex...): served as /<key>.txt, empty = off
                'indexNowKey' => (string) getenv('INDEXNOW_KEY'),
                // installed PWA (its manifest id) opening these pages in its window (scope_extensions), empty = off
                'hostWebApp' => (string) getenv('HOST_WEB_APP'),
                // Umami (audience measurement without cookies): both empty = no tracker, e.g. in dev
                'umamiScriptUrl' => (string) getenv('UMAMI_SCRIPT_URL'),
                'umamiWebsiteId' => (string) getenv('UMAMI_WEBSITE_ID'),
            ]);
    }

    /**
     * Whether composer installed the require-dev packages (false after install --no-dev).
     */
    private function devPackagesInstalled(): bool
    {
        return \Composer\InstalledVersions::getRootPackage()['dev'];
    }

    /**
     * @return list<string>
     */
    private function listFromEnv(string $name): array
    {
        return array_values(array_filter(
            array_map(trim(...), explode(',', (string) getenv($name))),
            static fn (string $value): bool => '' !== $value,
        ));
    }
}
