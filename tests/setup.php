<?php

declare(strict_types=1);

// tester --setup: runs in the runner process, around the parallel test processes
require __DIR__ . '/../vendor/autoload.php';

// CLI = production mode: Latte and the DI container never recheck their sources, a stale cache hides template changes
$clean = static fn () => Nette\Utils\FileSystem::delete(Tests\Support\TestContainer::TempDir);
$clean();
register_shutdown_function($clean);
