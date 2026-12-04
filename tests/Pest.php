<?php

declare(strict_types=1);

use Pharaonic\Laravel\Reacts\Tests\RefreshDatabaseTestCase;
use Pharaonic\Laravel\Reacts\Tests\TestCase;

uses(TestCase::class)->in('Feature', 'Unit');
uses(RefreshDatabaseTestCase::class)->in('RefreshDatabase');

/**
 * The package migration, as Laravel records it.
 */
const REACTS_MIGRATION = '2026_11_13_000001_create_pharaonic_reactions_table';
