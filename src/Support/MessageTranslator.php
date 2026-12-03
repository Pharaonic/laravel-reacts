<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Translation\Translator;

/**
 * The package's messages in the current locale, from the reacts:: translation
 * namespace (resources/lang, overridable in lang/vendor/reacts). Without a
 * translator, such as in a plain PHPUnit test, the English file is used.
 *
 * @internal
 */
final class MessageTranslator
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        $container = Container::getInstance();

        if ($container->bound('translator')) {
            $translator = $container->make('translator');

            if ($translator instanceof Translator) {
                $line = $translator->get('reacts::'.$key, self::strings($replace));

                if (is_string($line) && $line !== 'reacts::'.$key) {
                    return $line;
                }
            }
        }

        return self::english($key, $replace);
    }

    /**
     * A translation from the reacts:: namespace in the current locale, or null
     * when neither it nor the fallback locale has one.
     */
    public static function find(string $key): ?string
    {
        $container = Container::getInstance();

        if (! $container->bound('translator')) {
            return null;
        }

        $translator = $container->make('translator');

        if (! $translator instanceof Translator) {
            return null;
        }

        $line = $translator->get('reacts::'.$key);

        return is_string($line) && $line !== 'reacts::'.$key ? $line : null;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function english(string $key, array $replace): string
    {
        [$file, $item] = explode('.', $key, 2) + [1 => ''];
        $path = __DIR__.'/../../resources/lang/en/'.$file.'.php';
        $lines = is_file($path) ? require $path : [];
        $line = is_array($lines) && isset($lines[$item]) && is_string($lines[$item]) ? $lines[$item] : $key;

        foreach (self::strings($replace) as $name => $value) {
            $line = str_replace(':'.$name, $value, $line);
        }

        return $line;
    }

    /**
     * Replacements as strings, longest names first so ":value" never eats ":values".
     *
     * @param  array<string, string|int>  $replace
     * @return array<string, string>
     */
    private static function strings(array $replace): array
    {
        $strings = [];

        foreach ($replace as $name => $value) {
            $strings[$name] = (string) $value;
        }

        uksort($strings, function (string $a, string $b): int {
            return strlen($b) <=> strlen($a);
        });

        return $strings;
    }
}
