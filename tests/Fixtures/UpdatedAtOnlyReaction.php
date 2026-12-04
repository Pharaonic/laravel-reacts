<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Fixtures;

use Pharaonic\Laravel\Reacts\Models\Reaction;

/**
 * Keeps updated_at only, as a model does by setting CREATED_AT to null.
 */
class UpdatedAtOnlyReaction extends Reaction
{
    public const CREATED_AT = null;
}
