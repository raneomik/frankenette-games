<?php

declare(strict_types=1);

namespace App\Presentation\Accessory;

use App\Core\Runner\RunnerType;
use Contributte\Translation\Translator;
use Latte\Extension;
use Latte\Runtime\Html;
use Nette\Http\IRequest;
use Nette\Utils\Html as El;

final class LatteExtension extends Extension
{
	public function __construct(
	    private readonly RunnerType $runner,
	    private readonly Translator $translator,
	    private readonly IRequest $httpRequest,
	    private readonly string $canonicalUrl = '',
	    private readonly string $umamiScriptUrl = '',
	    private readonly string $umamiWebsiteId = '',
	) {
    }

	public function getFilters(): array
	{
		return [
		    // {link //this|canonical}: the same URL on the reference address (CANONICAL_URL)
		    'canonical' => $this->canonical(...),
		];
	}

	public function getFunctions(): array
	{
		return [
		    'runnerName' => fn(): string => $this->runner->value,
		    'runnerIconAsset' => $this->runner->faviconAsset(...),
		    'runnerImageAsset' => $this->runner->imageAsset(...),
		    'locale' => $this->translator->getLocale(...),
		    'locales' => fn(): array => $this->translator->getLocalesWhitelist() ?? [],
		    'tRoot' => fn(string $layout): string => __DIR__ . '/../' . $layout,
		    // null while UMAMI_SCRIPT_URL / UMAMI_WEBSITE_ID are not both set: no tracker
		    'umamiScript' => $this->umamiScript(...),
		    'ogLangForLocale' => fn(string $locale): string => match ($locale) {
		        'cs' => 'cs_CZ',
		        'en' => 'en_US',
		        'fr' => 'fr_FR',
		        default => $locale,
		    },
		];
	}

    private function canonical(string $url): string
    {
        $base = $this->httpRequest->getUrl()->getBaseUrl();
        if ('' === $this->canonicalUrl || ! str_starts_with($url, $base)) {
            return $url;
        }

        return rtrim($this->canonicalUrl, '/') . '/' . substr($url, \strlen($base));
    }

    private function umamiScript(): string|Html
    {
        $hasConfig = '' !== $this->umamiScriptUrl && '' !== $this->umamiWebsiteId;

        if (false === $hasConfig) {
            return '';
        }

        $statsScript = El::el('script', [
            'src' => $this->umamiScriptUrl,
            'data-website-id' => $this->umamiWebsiteId,
        ]);
        $statsScript->defer(val: true); // @phpstan-ignore argument.unknown

        return new Html($statsScript);
    }
}
