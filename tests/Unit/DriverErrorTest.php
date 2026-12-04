<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Reacts\Tests\Unit;

use Illuminate\Database\QueryException;
use PDOException;
use Pharaonic\Laravel\Reacts\Support\ReactionManager;
use PHPUnit\Framework\TestCase;

/**
 * Database errors are classified from the driver's error alone: Laravel adds
 * the statement and its bindings to the exception's message.
 */
class DriverErrorTest extends TestCase
{
    /**
     * PDO's errorInfo: SQLSTATE, driver code, and the driver's own text.
     *
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: bool}>
     */
    public function uniqueViolations(): array
    {
        return [
            'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", true],
            'mysql duplicate entry with key name' => ['23000', 1586, "Duplicate entry 'x' for key 'reactions_identity_unique'", true],
            'mysql not null' => ['23000', 1048, "Column 'reactor_id' cannot be null", false],
            'mysql foreign key' => ['23000', 1452, 'Cannot add or update a child row', false],
            'mysql gone away' => ['HY000', 2006, 'MySQL server has gone away', false],
            'pgsql unique violation' => ['23505', 7, 'ERROR:  duplicate key value violates unique constraint "reactions_identity_unique"', true],
            'pgsql not null' => ['23502', 7, 'ERROR:  null value in column "reactor_id"', false],
            'sqlite unique' => ['23000', 19, 'UNIQUE constraint failed: reactions.identity_hash', true],
            'sqlite unique, extended code' => ['23000', 2067, 'UNIQUE constraint failed: reactions.identity_hash', true],
            'sqlite not null' => ['23000', 19, 'NOT NULL constraint failed: reactions.reactor_id', false],
            'sqlite check quoting the unique text' => ['23000', 19, "CHECK constraint failed: x = 'UNIQUE constraint failed: '", false],
            'sqlite locked' => ['HY000', 5, 'database is locked', false],
            'unique code with another sqlstate' => ['HY000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", false],
            'sqlsrv duplicate key' => ['23000', 2627, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Violation of UNIQUE KEY constraint 'reactions_identity_unique'.", true],
            'sqlsrv unique index' => ['23000', 2601, "[Microsoft][ODBC Driver 18 for SQL Server][SQL Server]Cannot insert duplicate key row in object 'dbo.reactions' with unique index 'reactions_identity_unique'.", true],
        ];
    }

    /**
     * @dataProvider uniqueViolations
     */
    public function test_only_unique_violations_are_recognized(string $sqlState, ?int $driverCode, string $message, bool $unique): void
    {
        $this->assertSame($unique, ReactionManager::isUniqueViolation($this->exception($sqlState, $driverCode, $message)));
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: bool}>
     */
    public function snapshotConflicts(): array
    {
        return [
            'mariadb snapshot conflict' => ['HY000', 1020, "Record has changed since last read in table 'reactions'", true],
            'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', false],
            'mysql lock wait timeout' => ['HY000', 1205, 'Lock wait timeout exceeded', false],
            'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", false],
            'pgsql serialization failure' => ['40001', 7, 'ERROR:  could not serialize access', false],
            'sqlite locked' => ['HY000', 5, 'database is locked', false],
        ];
    }

    /**
     * @dataProvider snapshotConflicts
     */
    public function test_only_snapshot_conflicts_are_recognized(string $sqlState, ?int $driverCode, string $message, bool $conflict): void
    {
        $this->assertSame($conflict, ReactionManager::isSnapshotConflict($this->exception($sqlState, $driverCode, $message)));
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: bool}>
     */
    public function deadlocks(): array
    {
        return [
            'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', true],
            'deadlock code with another sqlstate' => ['HY000', 1213, 'Deadlock found when trying to get lock', true],
            'pgsql deadlock detected' => ['40P01', 7, 'ERROR:  deadlock detected', true],
            'pgsql serialization failure' => ['40001', 7, 'ERROR:  could not serialize access', true],
            'sqlsrv deadlock victim' => ['40001', 1205, 'Transaction was deadlocked on lock resources', true],
            'mariadb snapshot conflict' => ['HY000', 1020, "Record has changed since last read in table 'reactions'", false],
            'mysql lock wait timeout' => ['HY000', 1205, 'Lock wait timeout exceeded', false],
            'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", false],
            'sqlite locked' => ['HY000', 5, 'database is locked', false],
        ];
    }

    /**
     * @dataProvider deadlocks
     */
    public function test_only_deadlocks_are_recognized(string $sqlState, ?int $driverCode, string $message, bool $deadlock): void
    {
        $this->assertSame($deadlock, ReactionManager::isDeadlock($this->exception($sqlState, $driverCode, $message)));
    }

    public function test_bindings_never_change_the_classification(): void
    {
        // Laravel appends the statement with its bindings to the message.
        $exception = $this->exception('23000', 1048, "Column 'reactor_id' cannot be null", [
            'UNIQUE constraint failed: reactions.identity_hash',
            "Duplicate entry 'x' for key 'reactions_identity_unique'",
            "Record has changed since last read in table 'reactions'",
            'Deadlock found when trying to get lock',
        ]);

        $this->assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        $this->assertStringContainsString('Record has changed since last read', $exception->getMessage());
        $this->assertFalse(ReactionManager::isUniqueViolation($exception));
        $this->assertFalse(ReactionManager::isSnapshotConflict($exception));
        $this->assertFalse(ReactionManager::isDeadlock($exception));
    }

    public function test_the_driver_text_is_read_from_the_pdo_message_without_error_info(): void
    {
        $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: reactions.identity_hash', 23000);
        $exception = new QueryException('insert into "reactions" ...', ['NOT NULL'], $pdo);
        $exception->errorInfo = ['23000', 19];

        $this->assertTrue(ReactionManager::isUniqueViolation($exception));

        $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: reactions.reactor_id', 23000);
        $exception = new QueryException('insert into "reactions" ...', ['UNIQUE constraint failed: reactions.identity_hash'], $pdo);
        $exception->errorInfo = ['23000', 19];

        $this->assertFalse(ReactionManager::isUniqueViolation($exception));
    }

    /**
     * @param  list<string>  $bindings
     */
    private function exception(string $sqlState, ?int $driverCode, string $message, array $bindings = []): QueryException
    {
        $pdo = new PDOException('SQLSTATE['.$sqlState.']: '.$message);
        $pdo->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('insert into "reactions" values (?, ?, ?)', $bindings, $pdo);
    }
}
