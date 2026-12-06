<?php

/**
 * TEST: every translation file parses, holds only strings (an unquoted `word(…)` is a Neon entity) and has the same keys in every language (the other tests run in English only)
 */

declare(strict_types=1);

use Nette\Neon\Neon;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

/**
 * @param array<mixed> $tree
 * @return list<string>
 */
function keys(array $tree, string $prefix = ''): array
{
    $keys = [];
    foreach ($tree as $key => $value) {
        Assert::true(\is_array($value) || \is_string($value), "{$prefix}{$key} is a " . get_debug_type($value) . ': quote it');
        $keys = [...$keys, ...(\is_array($value) ? keys($value, "{$prefix}{$key}.") : ["{$prefix}{$key}"])];
    }
    sort($keys);

    return $keys;
}

$domains = [];
foreach (glob(__DIR__ . '/../i18n/*.neon') ?: [] as $file) {
    [$domain, $locale] = explode('.', basename($file, '.neon'));
    $domains[$domain][$locale] = keys(Neon::decodeFile($file)); // throws on a syntax error
}

foreach ($domains as $domain => $locales) {
    foreach ($locales as $locale => $keys) {
        Assert::same($locales['en'], $keys, "{$domain}.{$locale}");
    }
}
