<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Reacts\Models\Reaction;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\Post;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\SnapshotConflictPolicy;
use Pharaonic\Laravel\Reacts\Tests\Fixtures\User;
use Pharaonic\Laravel\Reacts\Tests\TestCase;

/**
 * The exception's message holds the statement's bindings, so a stored value
 * quoting a driver's error text must never change how an error is handled.
 */
class DatabaseErrorTest extends TestCase
{
    private const DISGUISE = "UNIQUE constraint failed: x' for key 'reactions_identity_unique' Record has changed since last read";

    protected function setUp(): void
    {
        parent::setUp();

        SnapshotConflictPolicy::$failures = 0;
        SnapshotConflictPolicy::$calls = 0;
        config(['pharaonic.reacts.policy' => SnapshotConflictPolicy::class]);
    }

    protected function tearDown(): void
    {
        $this->dropRefusal();

        parent::tearDown();
    }

    public function test_a_morph_type_quoting_error_texts_does_not_disguise_another_error(): void
    {
        Relation::morphMap([self::DISGUISE => User::class, 'post' => Post::class]);
        $user = User::create();
        $post = Post::create();
        $this->refuseInserts();

        try {
            $user->react($post, 'like');
            $this->fail('Another database error was reported as "already reacted".');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
            $this->assertStringContainsString('Record has changed since last read', $exception->getMessage());
        }

        // Not retried as a snapshot conflict either.
        $this->assertSame(1, SnapshotConflictPolicy::$calls);
        $this->assertSame(0, Reaction::query()->count());
    }

    /**
     * A trigger refusing every insert with an error that is neither a unique
     * violation nor a snapshot conflict.
     */
    private function refuseInserts(): void
    {
        switch (DB::connection()->getDriverName()) {
            case 'sqlite':
                DB::unprepared("create trigger reactions_refuse before insert on reactions begin select raise(abort, 'refused'); end");

                break;
            case 'mysql':
                DB::unprepared("create trigger reactions_refuse before insert on reactions for each row signal sqlstate '45000' set message_text = 'refused'");

                break;
            case 'pgsql':
                DB::unprepared("create function reactions_refuse() returns trigger as \$\$ begin raise exception 'refused'; end; \$\$ language plpgsql");
                DB::unprepared('create trigger reactions_refuse before insert on reactions for each row execute procedure reactions_refuse()');

                break;
            default:
                $this->markTestSkipped('No trigger for this driver.');
        }
    }

    private function dropRefusal(): void
    {
        if (! isset($this->app)) {
            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('drop trigger if exists reactions_refuse on reactions');
            DB::unprepared('drop function if exists reactions_refuse()');

            return;
        }

        DB::unprepared('drop trigger if exists reactions_refuse');
    }
}
