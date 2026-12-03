<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Support;

/**
 * Decides whether a change dispatches its reaction events: the
 * pharaonic.reacts.events setting, and the scopes opened by
 * Reaction::withoutReactionEvents().
 *
 * The decision is taken when the change is made, so a change made inside a
 * scope stays silent when its transaction commits after the scope ended.
 *
 * @internal
 */
final class EventSwitch
{
    private static int $suppressed = 0;

    /**
     * Run the callback with reaction events suppressed. Scopes nest, and the
     * previous state comes back even when the callback throws.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function suppress(callable $callback): mixed
    {
        self::$suppressed++;

        try {
            return $callback();
        } finally {
            self::$suppressed--;
        }
    }

    public static function enabled(): bool
    {
        return self::$suppressed === 0 && Settings::events();
    }
}
