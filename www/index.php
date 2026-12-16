<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

new Raneomik\NetteFrankenphp\RunnerFactory()
	->create(static fn (): App\Bootstrap => new App\Bootstrap(), $_SERVER['APP_RUNNER'] ?? 'nette')
	->run()
;
