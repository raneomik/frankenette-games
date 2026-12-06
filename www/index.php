<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

new Raneomik\NetteFrankenphp\RunnerFactory()
	->create($_SERVER['APP_RUNNER'] ?? 'nette', static fn (): App\Bootstrap => new App\Bootstrap())
	->run()
;
