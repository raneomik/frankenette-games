<?php

declare(strict_types=1);

namespace App\Presentation\Seo;

use Contributte\Translation\Translator;
use Nette;
use Nette\Application\Responses\TextResponse;

/**
 * robots.txt and sitemap.xml, generated so that the URLs follow the router and the host
 * (a static file would carry the production host into dev and every other deployment)
 */
final class SeoPresenter extends Nette\Application\UI\Presenter
{
    /**
     * the indexable pages; game rooms are noindex (random, short-lived addresses)
     */
    private const array Pages = [':Home:default', ':Game:RockPaperScissors:default', ':Game:TicTacToe:default', ':Game:Farkle:default'];

    public function __construct(
        private readonly Translator $translator,
        private readonly string $indexNowKey = '',
        private readonly string $hostWebApp = '',
    ) {
        parent::__construct();
    }

    /**
     * IndexNow ownership proof: search engines fetch /<key>.txt and expect the key in it;
     * the key is not a secret (it is public here), it only has to match what the deploy submits
     */
    public function actionIndexNowKey(string $key): void
    {
        if ('' === $this->indexNowKey || ! hash_equals($this->indexNowKey, $key)) {
            $this->error();
        }

        $this->getHttpResponse()->setContentType('text/plain', 'utf-8');
        $this->sendResponse(new TextResponse($key));
    }

    /**
     * confirms the scope_extensions of the host PWA's manifest: its id as key, every page of this origin in scope
     */
    public function actionWebAppOriginAssociation(): void
    {
        if ('' === $this->hostWebApp) {
            $this->error();
        }

        $this->sendJson([
            $this->hostWebApp => [
                'scope' => '/',
            ],
        ]);
    }

    public function renderSitemap(): void
    {
        $this->template->pages = self::Pages;
        $this->template->locales = $this->translator->getLocalesWhitelist() ?? [$this->translator->getDefaultLocale()];
    }
}
