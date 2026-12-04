<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Pharaonic\Laravel\Reacts\Support\ReactionManager;

/*
 * Database errors are classified from the driver's error alone: Laravel adds
 * the statement and its bindings to the exception's message.
 */

/**
 * A query exception with PDO's errorInfo: SQLSTATE, driver code, and the driver's own text.
 *
 * @param  list<string>  $bindings
 */
function driverQueryException(string $sqlState, ?int $driverCode, string $message, array $bindings = []): QueryException
{
    $pdo = new PDOException('SQLSTATE['.$sqlState.']: '.$message);
    $pdo->errorInfo = [$sqlState, $driverCode, $message];

    return new QueryException('testing', 'insert into "reactions" values (?, ?, ?)', $bindings, $pdo);
}

test('only unique violations are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $unique) {
    $this->assertSame($unique, ReactionManager::isUniqueViolation(driverQueryException($sqlState, $driverCode, $message)));
})->with([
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
]);

test('only snapshot conflicts are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $conflict) {
    $this->assertSame($conflict, ReactionManager::isSnapshotConflict(driverQueryException($sqlState, $driverCode, $message)));
})->with([
    'mariadb snapshot conflict' => ['HY000', 1020, "Record has changed since last read in table 'reactions'", true],
    'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', false],
    'mysql lock wait timeout' => ['HY000', 1205, 'Lock wait timeout exceeded', false],
    'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", false],
    'pgsql serialization failure' => ['40001', 7, 'ERROR:  could not serialize access', false],
    'sqlite locked' => ['HY000', 5, 'database is locked', false],
]);

test('only deadlocks are recognized', function (string $sqlState, ?int $driverCode, string $message, bool $deadlock) {
    $this->assertSame($deadlock, ReactionManager::isDeadlock(driverQueryException($sqlState, $driverCode, $message)));
})->with([
    'mysql deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', true],
    'deadlock code with another sqlstate' => ['HY000', 1213, 'Deadlock found when trying to get lock', true],
    'pgsql deadlock detected' => ['40P01', 7, 'ERROR:  deadlock detected', true],
    'pgsql serialization failure' => ['40001', 7, 'ERROR:  could not serialize access', true],
    'sqlsrv deadlock victim' => ['40001', 1205, 'Transaction was deadlocked on lock resources', true],
    'mariadb snapshot conflict' => ['HY000', 1020, "Record has changed since last read in table 'reactions'", false],
    'mysql lock wait timeout' => ['HY000', 1205, 'Lock wait timeout exceeded', false],
    'mysql duplicate entry' => ['23000', 1062, "Duplicate entry 'x' for key 'reactions_identity_unique'", false],
    'sqlite locked' => ['HY000', 5, 'database is locked', false],
]);

test('bindings never change the classification', function () {
    // Laravel appends the statement with its bindings to the message.
    $exception = driverQueryException('23000', 1048, "Column 'reactor_id' cannot be null", [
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
});

test('the driver text is read from the pdo message without error info', function () {
    $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: reactions.identity_hash', 23000);
    $exception = new QueryException('testing', 'insert into "reactions" ...', ['NOT NULL'], $pdo);
    $exception->errorInfo = ['23000', 19];

    $this->assertTrue(ReactionManager::isUniqueViolation($exception));

    $pdo = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 NOT NULL constraint failed: reactions.reactor_id', 23000);
    $exception = new QueryException('testing', 'insert into "reactions" ...', ['UNIQUE constraint failed: reactions.identity_hash'], $pdo);
    $exception->errorInfo = ['23000', 19];

    $this->assertFalse(ReactionManager::isUniqueViolation($exception));
});
