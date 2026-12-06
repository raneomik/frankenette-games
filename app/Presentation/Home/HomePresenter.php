<?php

declare(strict_types=1);

namespace App\Presentation\Home;

use App\Presentation\Accessory\Localized;
use Nette;

final class HomePresenter extends Nette\Application\UI\Presenter
{
    use Localized;

    public function actionDefault(): void
    {
        $request = $this->getHttpRequest();
        if ($request->getUrl()->getPath() !== $request->getUrl()->getBasePath()) {
            return;
        }

        $this->getHttpResponse()->addHeader('Vary', 'Accept-Language, Cookie');

        $preferred = $this->preferredLocale();
        if (null === $request->getHeader('Referer')
            && $preferred !== $this->translator->getLocale()
        ) {
            $this->redirect('this', [
                'locale' => $preferred,
            ]);
        }
    }
}
