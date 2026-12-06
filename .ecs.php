<?php

declare(strict_types=1);

use PhpCsFixer\Fixer\Import\NoUnusedImportsFixer;
use PhpCsFixer\Fixer\ControlStructure\YodaStyleFixer;
use PhpCsFixer\Fixer\Strict\DeclareStrictTypesFixer;
use Symplify\CodingStandard\Fixer\Spacing\SpaceAfterCommaHereNowDocFixer;
use Symplify\EasyCodingStandard\Config\ECSConfig;
use Symplify\CodingStandard\Fixer\ArrayNotation\StandaloneLineInMultilineArrayFixer;

return ECSConfig::configure()
    ->withPaths([
        __DIR__ . '/app',
        __DIR__ . '/tests',
    ])

    /** @phpstan-ignore-next-line */
    ->withRules([
        /** @phpstan-ignore-next-line */
        NoUnusedImportsFixer::class,
        DeclareStrictTypesFixer::class,
    ])

    ->withConfiguredRule(
        /** @phpstan-ignore-next-line */
        YodaStyleFixer::class,
        [
            'equal' => true,
            'identical' => true,
            'less_and_greater' => true,
        ],
    )

    ->withPreparedSets(
        arrays: true,
        comments: true,
        docblocks: true,
        spaces: true,
        namespaces: true,
        controlStructures: true,
        cleanCode: true,
    )

    ->withSkip([
        StandaloneLineInMultilineArrayFixer::class,
        SpaceAfterCommaHereNowDocFixer::class,
    ])
;
