<?php /** @noinspection PhpComposerExtensionStubsInspection */

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Driver\DriverRegistry;
use Aternos\Model\Driver\Mysqli\Mysqli;
use Aternos\Model\Driver\Mysqli\MysqliConnectionException;
use Aternos\Model\Query\SelectField;
use Aternos\Model\Test\Src\MysqliTestModel;
use mysqli as MysqliConnection;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Runs against a real MariaDB/MySQL server, skipped unless MODEL_TEST_MYSQLI_HOST is set, e.g.:
 * docker run -d --rm -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=data -p 127.0.0.1:3306:3306 mariadb
 * MODEL_TEST_MYSQLI_HOST=127.0.0.1 MODEL_TEST_MYSQLI_PORT=3306 vendor/bin/phpunit
 */
#[RequiresPhpExtension('mysqli')]
class MysqliIntegrationTest extends TestCase
{
    protected Mysqli $driver;
    protected MysqliConnection $other;

    protected function setUp(): void
    {
        $host = getenv("MODEL_TEST_MYSQLI_HOST");
        if (!$host) {
            $this->markTestSkipped("MODEL_TEST_MYSQLI_HOST is not set.");
        }
        $port = (int)(getenv("MODEL_TEST_MYSQLI_PORT") ?: 3306);
        $user = getenv("MODEL_TEST_MYSQLI_USER") ?: "root";
        $password = getenv("MODEL_TEST_MYSQLI_PASSWORD") ?: null;
        $database = getenv("MODEL_TEST_MYSQLI_DATABASE") ?: "data";

        $this->driver = new Mysqli($host, $port, $user, $password, null, $database);
        DriverRegistry::getInstance()->registerDriver($this->driver);

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->other = new MysqliConnection($host, $user, $password, $database, $port);
        $this->other->query("DROP TABLE IF EXISTS `model_test`");
        $this->other->query("CREATE TABLE `model_test` (`id` VARCHAR(32) PRIMARY KEY, `number` INT) ENGINE=InnoDB");
        $this->other->query("INSERT INTO `model_test` (`id`, `number`) VALUES ('a', 10), ('b', 10)");
    }

    protected function tearDown(): void
    {
        if (isset($this->other)) {
            $this->other->query("DROP TABLE IF EXISTS `model_test`");
            $this->other->query("DROP TABLE IF EXISTS `model_test_pad`");
            $this->other->close();
        }
    }

    /**
     * Read a value with the second connection
     */
    protected function number(string $id): ?int
    {
        $row = $this->other->query("SELECT `number` FROM `model_test` WHERE `id` = '" . $id . "'")->fetch_assoc();
        return $row["number"] === null ? null : (int)$row["number"];
    }

    protected function set(string $id, int $number): int
    {
        return MysqliTestModel::update(["number" => $number], ["id" => $id])->getAffectedRows();
    }

    public function testCommit(): void
    {
        MysqliTestModel::transaction(function () {
            $this->assertEquals(1, $this->set("a", 6));
            $this->set("b", 14);
            // not visible to another connection before the commit
            $this->assertEquals(10, $this->number("a"));
        });

        $this->assertEquals(6, $this->number("a"));
        $this->assertEquals(14, $this->number("b"));
    }

    public function testRollback(): void
    {
        try {
            MysqliTestModel::transaction(function () {
                $this->set("a", 6);
                throw new RuntimeException("fail");
            });
            $this->fail("The transaction did not throw.");
        } catch (RuntimeException) {
        }

        $this->assertEquals(10, $this->number("a"));
        $this->assertFalse($this->driver->inTransaction());
    }

    public function testLostConnectionThrowsInsideTransaction(): void
    {
        $connectionId = MysqliTestModel::select(["id" => "a"], fields: [
            (new SelectField("CONNECTION_ID() AS `cid`"))->setRaw()
        ])[0]->getField("cid");

        try {
            MysqliTestModel::transaction(function () use ($connectionId) {
                $this->set("a", 6);
                $this->other->query("KILL " . $connectionId);
                usleep(100000);
                $this->set("b", 6);
            });
            $this->fail("The transaction did not throw.");
        } catch (MysqliConnectionException) {
        }

        // nothing was committed, neither the first update nor the second one on a new connection
        $this->assertEquals(10, $this->number("a"));
        $this->assertEquals(10, $this->number("b"));

        // outside a transaction, the driver reconnects
        $this->assertEquals(1, $this->set("a", 6));
        $this->assertEquals(6, $this->number("a"));
    }

    public function testDeadlockRetriesWholeTransaction(): void
    {
        $this->other->query("CREATE TABLE IF NOT EXISTS `model_test_pad` (`id` INT PRIMARY KEY) ENGINE=InnoDB");
        $calls = 0;
        $otherOpen = false;
        try {
            MysqliTestModel::transaction(function () use (&$calls, &$otherOpen) {
                $calls++;
                if ($otherOpen) {
                    // the deadlock rolled this transaction back, so the other one got its lock: let it go
                    $this->other->reap_async_query();
                    $this->other->query("ROLLBACK");
                    $otherOpen = false;
                }
                $this->set("a", 11);
                if ($calls === 1) {
                    // the other connection does more work, so this transaction is the deadlock victim
                    $this->other->query("START TRANSACTION");
                    $this->other->query("UPDATE `model_test` SET `number` = 100 WHERE `id` = 'b'");
                    for ($i = 0; $i < 50; $i++) {
                        $this->other->query("INSERT INTO `model_test_pad` VALUES (" . $i . ")");
                    }
                    $this->other->query("UPDATE `model_test` SET `number` = 100 WHERE `id` = 'a'", MYSQLI_ASYNC);
                    $otherOpen = true;
                    usleep(200000);
                }
                $this->set("b", 11);
                if ($calls === 1) {
                    $this->fail("No deadlock happened.");
                }
            });
        } finally {
            if ($otherOpen) {
                $this->other->reap_async_query();
                $this->other->query("ROLLBACK");
            }
        }

        $this->assertEquals(2, $calls);
        $this->assertEquals(11, $this->number("a"));
        $this->assertEquals(11, $this->number("b"));
    }
}
