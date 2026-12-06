<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Symplify\CodingStandard\Fixer\Spacing\SpaceAfterCommaHereNowDocFixer;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/www',
        __DIR__ . '/tests',
    ])
    // uncomment to reach your current PHP version
     ->withPreparedSets(
         deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        namedArgs: true,
    )
     ->withPhpSets(php85: true)
;
