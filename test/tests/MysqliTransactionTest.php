<?php

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Driver\Mysqli\MysqliConnectionException;
use Aternos\Model\Driver\Mysqli\MysqliException;
use Aternos\Model\Test\Src\FakeTransactionMysqli;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MysqliTransactionTest extends TestCase
{
    protected FakeTransactionMysqli $driver;

    protected function setUp(): void
    {
        $this->driver = new FakeTransactionMysqli();
    }

    public function testCommit(): void
    {
        $result = $this->driver->transaction(function (FakeTransactionMysqli $driver) {
            $this->assertSame($this->driver, $driver);
            $this->assertTrue($driver->inTransaction());
            return 42;
        });

        $this->assertEquals(42, $result);
        $this->assertEquals(["START TRANSACTION", "COMMIT"], $this->driver->statements);
        $this->assertFalse($this->driver->inTransaction());
    }

    public function testRollbackAndRethrow(): void
    {
        $exception = new RuntimeException("fail");
        try {
            $this->driver->transaction(fn() => throw $exception);
            $this->fail("The transaction did not throw.");
        } catch (RuntimeException $e) {
            $this->assertSame($exception, $e);
        }

        $this->assertEquals(["START TRANSACTION", "ROLLBACK"], $this->driver->statements);
        $this->assertFalse($this->driver->inTransaction());
    }

    public function testDeadlockRetriesWholeCallback(): void
    {
        $calls = 0;
        $result = $this->driver->transaction(function () use (&$calls) {
            $calls++;
            if ($calls < 3) {
                throw new MysqliException("Deadlock found", 1213);
            }
            return "done";
        });

        $this->assertEquals("done", $result);
        $this->assertEquals(3, $calls);
        $this->assertEquals([
            "START TRANSACTION", "ROLLBACK",
            "START TRANSACTION", "ROLLBACK",
            "START TRANSACTION", "COMMIT"
        ], $this->driver->statements);
    }

    public function testDeadlockGivesUpAfterThreeRetries(): void
    {
        $calls = 0;
        try {
            $this->driver->transaction(function () use (&$calls) {
                $calls++;
                throw new MysqliException("Deadlock found", 1213);
            });
            $this->fail("The transaction did not throw.");
        } catch (MysqliException $e) {
            $this->assertEquals(1213, $e->getCode());
        }

        $this->assertEquals(4, $calls);
        $this->assertFalse($this->driver->inTransaction());
    }

    public function testDeadlockOnCommitRetries(): void
    {
        $this->driver->commitException = new MysqliException("Deadlock found", 1213);
        $calls = 0;
        $this->driver->transaction(function () use (&$calls) {
            $calls++;
        });

        $this->assertEquals(2, $calls);
        $this->assertEquals(["START TRANSACTION", "ROLLBACK", "START TRANSACTION", "COMMIT"], $this->driver->statements);
    }

    public function testConnectionErrorIsNotRetried(): void
    {
        $calls = 0;
        try {
            $this->driver->transaction(function () use (&$calls) {
                $calls++;
                throw new MysqliConnectionException("MySQL server has gone away", 2006);
            });
            $this->fail("The transaction did not throw.");
        } catch (MysqliConnectionException) {
        }

        $this->assertEquals(1, $calls);
        $this->assertEquals(["START TRANSACTION", "ROLLBACK"], $this->driver->statements);
    }

    public function testOtherErrorIsNotRetried(): void
    {
        $calls = 0;
        try {
            $this->driver->transaction(function () use (&$calls) {
                $calls++;
                throw new MysqliException("Out of range value", 1264);
            });
            $this->fail("The transaction did not throw.");
        } catch (MysqliException) {
        }

        $this->assertEquals(1, $calls);
    }

    public function testNestingThrows(): void
    {
        try {
            $this->driver->transaction(fn() => $this->driver->transaction(fn() => null));
            $this->fail("The nested transaction did not throw.");
        } catch (LogicException) {
        }

        $this->assertEquals(["START TRANSACTION", "ROLLBACK"], $this->driver->statements);
        $this->assertFalse($this->driver->inTransaction());
    }

    public function testNoStatementRetriesInsideTransaction(): void
    {
        $this->assertTrue($this->driver->getStatementRetries()->canRetry(2006));
        $this->assertTrue($this->driver->getStatementRetries()->canRetry(1213));

        $this->driver->transaction(function () {
            $this->assertFalse($this->driver->getStatementRetries()->canRetry(2006));
            $this->assertFalse($this->driver->getStatementRetries()->canRetry(2013));
            $this->assertFalse($this->driver->getStatementRetries()->canRetry(1213));
        });
    }
}
