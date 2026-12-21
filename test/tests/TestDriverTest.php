<?php

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Driver\DriverRegistry;
use Aternos\Model\Driver\Test\TestDriver;
use Aternos\Model\GenericModel;
use Aternos\Model\ModelRegistry;
use Aternos\Model\Query\AggregateFunction;
use Aternos\Model\Query\Conjunction;
use Aternos\Model\Query\CountField;
use Aternos\Model\Query\DeleteQuery;
use Aternos\Model\Query\Direction;
use Aternos\Model\Query\MaxField;
use Aternos\Model\Query\MinField;
use Aternos\Model\Query\SelectField;
use Aternos\Model\Query\SelectQuery;
use Aternos\Model\Query\SumField;
use Aternos\Model\Query\UpdateField;
use Aternos\Model\Driver\Features\TransactionalInterface;
use Aternos\Model\Query\WhereCondition;
use Aternos\Model\Query\WhereGroup;
use Aternos\Model\Test\Src\FailingDriver;
use Aternos\Model\Test\Src\FailingTestModel;
use Aternos\Model\Test\Src\FakeDriverException;
use Aternos\Model\Test\Src\TestModel;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TestDriverTest extends TestCase
{
    protected function setUp(): void
    {
        GenericModel::enableRegistry();
        $testData = "ABCDEFGHIJ";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }
    }

    public function testGet(): void
    {
        $model = TestModel::get("1B");
        $this->assertEquals("1B", $model->id);
        $this->assertEquals("B", $model->text);
        $this->assertEquals(1, $model->number);
    }

    public function testGetOnNonExistingTable(): void
    {
        /** @var TestDriver $driver */
        $driver = DriverRegistry::getInstance()->getDriver("test");
        $driver->clearTables();

        $model = TestModel::get("1B");
        $this->assertNull($model);
    }

    public function testGetNull(): void
    {
        $model = TestModel::get("DOES_NOT_EXIST");
        $this->assertNull($model);
    }

    public function testDelete(): void
    {
        $model = TestModel::get("1B");
        $this->assertSame($model, $model->delete());
        $this->assertNull(TestModel::get("1B"));
    }

    public function testDeleteMissingModel(): void
    {
        $model = new TestModel("DOES_NOT_EXIST");
        $this->assertSame($model, $model->delete());
    }

    public function testDeleteWithoutId(): void
    {
        $model = new TestModel();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Can't delete a model of 'test' without an id.");
        $model->delete();
    }

    public function testDeleteThrowsDriverException(): void
    {
        DriverRegistry::getInstance()->registerDriver(new FailingDriver());
        $model = new FailingTestModel("1");
        $this->expectException(FakeDriverException::class);
        $model->delete();
    }

    public function testSaveNew(): void
    {
        $model = new TestModel();
        $model->id = "10K";
        $model->text = "K";
        $model->number = 10;
        $this->assertSame($model, $model->save());
        $getModel = TestModel::get("10K");
        $this->assertEquals("10K", $getModel->id);
        $this->assertEquals("K", $getModel->text);
        $this->assertEquals(10, $getModel->number);
    }

    public function testSaveThrowsDriverException(): void
    {
        DriverRegistry::getInstance()->registerDriver(new FailingDriver());
        DriverRegistry::getInstance()->getTestDriver()->clearEntries(FailingTestModel::getName());
        $model = new FailingTestModel("1");
        try {
            $model->save();
            $this->fail("save() should throw the exception of the failing driver.");
        } catch (FakeDriverException) {
        }

        // the test driver is saved to first and keeps the model
        $this->assertNotNull(FailingTestModel::get("1"));
    }

    public function testSaveGeneratesId(): void
    {
        $model = new TestModel();
        $model->text = "generated";
        $this->assertSame($model, $model->save());

        // e.g. "a8Kz0QpL3mNx7RtY"
        $this->assertMatchesRegularExpression('/^[0-9a-zA-Z]{16}$/', $model->getId());
        $this->assertSame($model, TestModel::get($model->getId()));
    }

    public function testSaveExisting(): void
    {
        $model = TestModel::get("1B");
        $model->text = "Z";
        $this->assertSame($model, $model->save());
        $getModel = TestModel::get("1B");
        $this->assertEquals("1B", $getModel->id);
        $this->assertEquals("Z", $getModel->text);
        $this->assertEquals(1, $getModel->number);
    }

    public function testSelect(): void
    {
        $models = TestModel::select();
        $this->assertCount(10, $models);
        $this->assertEquals("1B", $models[1]->id);
        $this->assertEquals("B", $models[1]->text);
        $this->assertEquals(1, $models[1]->number);
        $this->assertEquals("9J", $models[9]->id);
        $this->assertEquals("J", $models[9]->text);
        $this->assertEquals(9, $models[9]->number);
    }

    public function testSelectWhere(): void
    {
        $models = TestModel::select(["number" => 1]);
        $this->assertCount(1, $models);
        $this->assertEquals("1B", $models[0]->id);
        $this->assertEquals("B", $models[0]->text);
        $this->assertEquals(1, $models[0]->number);
    }

    public function testSelectWhereOr(): void
    {
        $models = TestModel::select(new WhereGroup([
            new WhereCondition("number", 1),
            new WhereCondition("number", 2)
        ], Conjunction::OR));
        $this->assertCount(2, $models);
        $this->assertEquals("1B", $models[0]->id);
        $this->assertEquals("B", $models[0]->text);
        $this->assertEquals(1, $models[0]->number);
        $this->assertEquals("2C", $models[1]->id);
        $this->assertEquals("C", $models[1]->text);
        $this->assertEquals(2, $models[1]->number);
    }

    public function testSelectNotEqual(): void
    {
        $models = TestModel::select([["number", "!=", 1]]);
        $this->assertCount(9, $models);
        foreach ($models as $model) {
            $this->assertNotEquals(1, $model->number);
        }
    }

    public function testSelectGreaterThan(): void
    {
        $models = TestModel::select([["number", ">", 5]]);
        $this->assertCount(4, $models);
        foreach ($models as $model) {
            $this->assertGreaterThan(1, $model->number);
        }
    }

    public function testSelectGreaterThanOrEqual(): void
    {
        $models = TestModel::select([["number", ">=", 5]]);
        $this->assertCount(5, $models);
        foreach ($models as $model) {
            $this->assertGreaterThanOrEqual(1, $model->number);
        }
    }

    public function testSelectLessThan(): void
    {
        $models = TestModel::select([["number", "<", 5]]);
        $this->assertCount(5, $models);
        foreach ($models as $model) {
            $this->assertLessThan(5, $model->number);
        }
    }

    public function testSelectLessThanOrEqual(): void
    {
        $models = TestModel::select([["number", "<=", 5]]);
        $this->assertCount(6, $models);
        foreach ($models as $model) {
            $this->assertLessThanOrEqual(5, $model->number);
        }
    }

    public function testSelectLike(): void
    {
        $models = TestModel::select([["text", "LIKE", "A"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("0A", $models[0]->id);
        $this->assertEquals("A", $models[0]->text);
        $this->assertEquals(0, $models[0]->number);
    }

    public function testSelectNotLike(): void
    {
        $models = TestModel::select([["text", "NOT LIKE", "A"]]);
        $this->assertCount(9, $models);
        foreach ($models as $model) {
            $this->assertNotEquals("A", $model->text);
        }
    }

    public function testSelectLikeStart(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TEST";
        $model->number = 10;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "T%"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TEST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeEnd(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TEST";
        $model->number = 10;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "%T"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TEST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeMiddle(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TEST";
        $model->number = 10;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "%ES%"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TEST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeStartEnd(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TEST";
        $model->number = 10;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "T%T"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TEST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeSingleChar(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TEST";
        $model->number = 10;
        $model->save();

        $model = new TestModel();
        $model->id = "11TESAT";
        $model->text = "TESAT";
        $model->number = 11;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "TE_T"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TEST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeLineBreak(): void
    {
        $model = new TestModel();
        $model->id = "10TEST";
        $model->text = "TE\nST";
        $model->number = 10;
        $model->save();

        $models = TestModel::select([["text", "LIKE", "T%T"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10TEST", $models[0]->id);
        $this->assertEquals("TE\nST", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectLikeEscaping(): void
    {
        $model = new TestModel();
        $model->id = "10T%T";
        $model->text = "T%T";
        $model->number = 10;
        $model->save();

        $model = new TestModel();
        $model->id = "11TEST";
        $model->text = "TEST";
        $model->number = 11;
        $model->save();


        $models = TestModel::select([["text", "LIKE", "T\\%T"]]);
        $this->assertCount(1, $models);
        $this->assertEquals("10T%T", $models[0]->id);
        $this->assertEquals("T%T", $models[0]->text);
        $this->assertEquals(10, $models[0]->number);
    }

    public function testSelectOrder(): void
    {
        $models = TestModel::select(order: ["number" => Direction::DESCENDING]);
        $this->assertCount(10, $models);
        $this->assertEquals("9J", $models[0]->id);
        $this->assertEquals("J", $models[0]->text);
        $this->assertEquals(9, $models[0]->number);
        $this->assertEquals("0A", $models[9]->id);
        $this->assertEquals("A", $models[9]->text);
        $this->assertEquals(0, $models[9]->number);
    }

    public function testSelectLimit(): void
    {
        $models = TestModel::select(limit: 5);
        $this->assertCount(5, $models);
        $this->assertEquals("0A", $models[0]->id);
        $this->assertEquals("A", $models[0]->text);
        $this->assertEquals(0, $models[0]->number);
        $this->assertEquals("4E", $models[4]->id);
        $this->assertEquals("E", $models[4]->text);
        $this->assertEquals(4, $models[4]->number);
    }

    public function testSelectLimitOffset(): void
    {
        $models = TestModel::select(limit: [5, 5]);
        $this->assertCount(5, $models);
        $this->assertEquals("5F", $models[0]->id);
        $this->assertEquals("F", $models[0]->text);
        $this->assertEquals(5, $models[0]->number);
        $this->assertEquals("9J", $models[4]->id);
        $this->assertEquals("J", $models[4]->text);
        $this->assertEquals(9, $models[4]->number);
    }

    public function testSelectFields(): void
    {
        $models = TestModel::select(fields: ["id", "number"]);
        $this->assertCount(10, $models);
        $this->assertEquals("1B", $models[1]->id);
        $this->assertNull($models[1]->text);
        $this->assertEquals(1, $models[1]->number);
        $this->assertEquals("9J", $models[9]->id);
        $this->assertNull($models[9]->text);
        $this->assertEquals(9, $models[9]->number);
    }

    public function testSelectCount(): void
    {
        $count = TestModel::count();
        $this->assertEquals(10, $count);
    }

    public function testSelectSum(): void
    {
        $result = TestModel::select(fields: [new SumField("number")]);
        $this->assertEquals(45, $result[0]->number);

        // test if data wasn't changed
        $models = TestModel::select();
        $this->assertCount(10, $models);
        foreach ($models as $model) {
            $this->assertNotEquals(45, $model->number);
        }
    }

    public function testSelectAverage(): void
    {
        $result = TestModel::select(fields: [
            new SelectField("number")
                ->setAlias("average")
                ->setFunction(AggregateFunction::AVERAGE)]);
        $this->assertEquals(4.5, $result[0]->getField("average"));
    }

    public function testSelectGroup(): void
    {
        $model = new TestModel();
        $model->id = "1K";
        $model->text = "K";
        $model->number = 1;
        $model->save();

        $models = TestModel::select(group: ["number"]);
        $this->assertCount(10, $models);
    }

    public function testSelectGroupCount(): void
    {
        $model = new TestModel();
        $model->id = "1K";
        $model->text = "K";
        $model->number = 1;
        $model->save();

        $models = TestModel::select(fields: [new CountField(), new SelectField("number")], group: ["number"]);
        $this->assertCount(10, $models);
        foreach ($models as $model) {
            if ($model->number === 1) {
                $this->assertEquals(2, $model->getField("count"));
            } else {
                $this->assertEquals(1, $model->getField("count"));
            }
        }
    }

    public function testSelectGroupSum(): void
    {
        $model = new TestModel();
        $model->id = "5K";
        $model->text = "K";
        $model->number = 5;
        $model->save();

        $models = TestModel::select(fields: [
            new SumField("number")->setAlias("sum"),
            new SelectField("number")],
            group: ["number"]
        );
        $this->assertCount(10, $models);
        foreach ($models as $model) {
            if ($model->number === 5) {
                $this->assertEquals(10, $model->getField("sum"));
            } else {
                $this->assertEquals($model->number, $model->getField("sum"));
            }
        }
    }

    public function testSelectGroupAverage(): void
    {
        $model = new TestModel();
        $model->id = "5A";
        $model->text = "A";
        $model->number = 5;
        $model->save();

        $models = TestModel::select(fields: [
            new SelectField("number")
                ->setAlias("average")
                ->setFunction(AggregateFunction::AVERAGE),
            new SelectField("number"),
            new SelectField("text"),
        ], group: ["text"]);

        $this->assertCount(10, $models);
        foreach ($models as $model) {
            if ($model->text === "A") {
                $this->assertEquals(2.5, $model->getField("average"));
            } else {
                $this->assertEquals($model->number, $model->getField("average"));
            }
        }
    }

    public function testSelectGroupMin(): void
    {
        $model = new TestModel();
        $model->id = "-5A";
        $model->text = "A";
        $model->number = -5;
        $model->save();

        $models = TestModel::select(fields: [
            new MinField("number"),
            new SelectField("number"),
            new SelectField("text"),
        ], group: ["text"]);

        $this->assertCount(10, $models);
        foreach ($models as $model) {
            if ($model->text === "A") {
                $this->assertEquals(-5, $model->getField("number"));
            } else {
                $this->assertEquals($model->number, $model->getField("number"));
            }
        }
    }

    public function testSelectGroupMax(): void
    {
        $model = new TestModel();
        $model->id = "5A";
        $model->text = "A";
        $model->number = 5;
        $model->save();

        $models = TestModel::select(fields: [
            new MaxField("number"),
            new SelectField("number"),
            new SelectField("text"),
        ], group: ["text"]);

        $this->assertCount(10, $models);
        foreach ($models as $model) {
            if ($model->text === "A") {
                $this->assertEquals(5, $model->getField("number"));
            } else {
                $this->assertEquals($model->number, $model->getField("number"));
            }
        }
    }

    public function testUpdate(): void
    {
        TestModel::disableRegistry();
        $model = TestModel::get("1B");
        $this->assertEquals("B", $model->text);

        $model = new TestModel();
        $model->id = "2B";
        $model->text = "B";
        $model->number = 2;
        $model->save();

        $result = TestModel::update(["text" => "C"], ["text" => "B"]);
        $this->assertEquals(2, $result->getAffectedRows());

        $model = TestModel::get("1B");
        $this->assertEquals("C", $model->text);
        $model = TestModel::get("2B");
        $this->assertEquals("C", $model->text);
    }

    public function testDeleteQuery(): void
    {
        TestModel::disableRegistry();
        $this->assertNotNull(TestModel::get("1B"));

        $model = new TestModel();
        $model->id = "2B";
        $model->text = "B";
        $model->number = 2;
        $model->save();

        $result = TestModel::query(new DeleteQuery(["text" => "B"]));
        $this->assertEquals(2, $result->getAffectedRows());

        $model = TestModel::get("1B");
        $this->assertNull($model);
        $model = TestModel::get("2B");
        $this->assertNull($model);
    }

    public function testOrderBeforeLimit(): void
    {
        $result = TestModel::select(order: ["number" => Direction::DESCENDING], limit: 3);

        $this->assertEquals(9, $result[0]->number);
        $this->assertEquals(8, $result[1]->number);
        $this->assertEquals(7, $result[2]->number);
    }

    public function testSelectDistinct(): void
    {
        TestModel::clearTestEntries();

        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }

        $result = TestModel::query(new SelectQuery()->distinct());

        $this->assertEquals(12, $result->count());
        for ($i = 0; $i < 12; $i++) {
            $this->assertEquals($i, $result[$i]->number);
            $this->assertEquals($testData[$i], $result[$i]->text);
        }
    }

    public function testSelectDistinctField(): void
    {
        TestModel::clearTestEntries();

        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }

        $result = TestModel::query(new SelectQuery()->distinct()->fields(["text"]));

        $this->assertEquals(7, $result->count());
        $this->assertEquals("A", $result[0]->text);
        $this->assertEquals("B", $result[1]->text);
        $this->assertEquals("C", $result[2]->text);
        $this->assertEquals("D", $result[3]->text);
        $this->assertEquals("E", $result[4]->text);
        $this->assertEquals("F", $result[5]->text);
        $this->assertEquals("G", $result[6]->text);
    }

    public function testSelectDistinctBeforeLimit(): void
    {
        TestModel::clearTestEntries();

        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }

        $result = TestModel::query(new SelectQuery()->distinct()->fields(["text"])->limit(5));

        $this->assertEquals(5, $result->count());
        $this->assertEquals("A", $result[0]->text);
        $this->assertEquals("B", $result[1]->text);
        $this->assertEquals("C", $result[2]->text);
        $this->assertEquals("D", $result[3]->text);
        $this->assertEquals("E", $result[4]->text);
    }

    public function testSelectDistinctWithNull(): void
    {
        TestModel::clearTestEntries();

        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }
        TestModel::addTestEntry([
            "id" => "101",
            "text" => null,
            "number" => 101
        ]);

        $result = TestModel::query(new SelectQuery()->distinct()->fields(["text"]));

        $this->assertEquals(8, $result->count());
        $this->assertEquals("A", $result[0]->text);
        $this->assertEquals("B", $result[1]->text);
        $this->assertEquals("C", $result[2]->text);
        $this->assertEquals("D", $result[3]->text);
        $this->assertEquals("E", $result[4]->text);
        $this->assertEquals("F", $result[5]->text);
        $this->assertEquals("G", $result[6]->text);
        $this->assertEquals(null, $result[7]->text);
    }

    public function testSelectDistinctWithNullAlias(): void
    {
        TestModel::clearTestEntries();

        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }
        TestModel::addTestEntry([
            "id" => "101",
            "text" => null,
            "number" => 101
        ]);

        $result = TestModel::query(new SelectQuery()->distinct()->fields([
            new SelectField("text")->setAlias("text_alias")
        ]));

        $this->assertEquals(8, $result->count());
        $this->assertEquals("A", $result[0]->getField("text_alias"));
        $this->assertEquals("B", $result[1]->getField("text_alias"));
        $this->assertEquals("C", $result[2]->getField("text_alias"));
        $this->assertEquals("D", $result[3]->getField("text_alias"));
        $this->assertEquals("E", $result[4]->getField("text_alias"));
        $this->assertEquals("F", $result[5]->getField("text_alias"));
        $this->assertEquals("G", $result[6]->getField("text_alias"));
        $this->assertEquals(null, $result[7]->getField("text_alias"));
    }

    public function testSelectDistinctWithAggregateAndGroup(): void
    {
        TestModel::clearTestEntries();
        // Insert multiple rows with duplicate 'text' values
        $testData = "AABCCDDDEEFG";
        foreach (str_split($testData) as $i => $char) {
            TestModel::addTestEntry([
                "id" => $i . $char,
                "text" => $char,
                "number" => $i
            ]);
        }

        $query = new SelectQuery()
            ->distinct()
            ->fields([
                new CountField(),
            ])
            ->groupBy(["text"])
            ->orderBy([CountField::COUNT_FIELD => Direction::ASCENDING]);
        $result = TestModel::query($query);

        $this->assertEquals(3, $result->count());
        $this->assertEquals(1, $result[0]->getField(CountField::COUNT_FIELD));
        $this->assertEquals(2, $result[1]->getField(CountField::COUNT_FIELD));
        $this->assertEquals(3, $result[2]->getField(CountField::COUNT_FIELD));
    }

    public function testGetWithRegistry(): void
    {
        $id = "0A";
        $this->assertNull(ModelRegistry::getInstance()->get(TestModel::class, $id));

        $item = TestModel::get($id);
        $this->assertInstanceOf(TestModel::class, $item);
        $this->assertEquals($item->getId(), $id);
        $this->assertSame($item, ModelRegistry::getInstance()->get(TestModel::class, $id));

        $item2 = TestModel::get($id, update: true);
        $this->assertInstanceOf(TestModel::class, $item2);
        $this->assertEquals($item2->getId(), $id);
        $this->assertNotSame($item, $item2);
        $this->assertSame($item2, ModelRegistry::getInstance()->get(TestModel::class, $id));
        $this->assertNotSame($item, ModelRegistry::getInstance()->get(TestModel::class, $id));

        $item3 = TestModel::get($id, update: true, saveToRegistry: false);
        $this->assertInstanceOf(TestModel::class, $item3);
        $this->assertEquals($item3->getId(), $id);
        $this->assertNotSame($item, $item3);
        $this->assertNotSame($item2, $item3);
        $this->assertSame($item2, ModelRegistry::getInstance()->get(TestModel::class, $id));
    }

    public function testSaveWithRegistry(): void
    {
        $item = new TestModel();
        $this->assertNull($item->getId());

        $item->save(false);
        $this->assertNull(ModelRegistry::getInstance()->get(TestModel::class, $item->id));

        // Models are only added to the registry when they are saved for the first time
        $item->save();
        $this->assertNull(ModelRegistry::getInstance()->get(TestModel::class, $item->id));

        // Reset id to create a new model
        $item->setId(null);

        $item->save();
        $this->assertSame($item, ModelRegistry::getInstance()->get(TestModel::class, $item->id));
    }

    public function testUpdateRelative(): void
    {
        TestModel::disableRegistry();
        $result = TestModel::update([UpdateField::add("number", 10)], ["id" => "3D"]);
        $this->assertEquals(1, $result->getAffectedRows());
        $this->assertEquals(13, TestModel::get("3D")->number);

        TestModel::update([UpdateField::add("number", -4)], ["id" => "3D"]);
        $this->assertEquals(9, TestModel::get("3D")->number);
    }

    public function testUpdateRelativeNullStaysNull(): void
    {
        TestModel::disableRegistry();
        TestModel::addTestEntry(["id" => "null", "text" => "X", "number" => null]);
        TestModel::update([UpdateField::add("number", 1)], ["id" => "null"]);
        $this->assertNull(TestModel::get("null")->number);
    }

    public function testUpdateRelativeWithCondition(): void
    {
        TestModel::disableRegistry();
        $subtract = fn(int $amount) => TestModel::update(
            [UpdateField::add("number", -$amount)],
            ["id" => "5F", ["number", ">=", $amount]]
        )->getAffectedRows();

        $this->assertEquals(1, $subtract(3));
        $this->assertEquals(2, TestModel::get("5F")->number);
        $this->assertEquals(0, $subtract(3));
        $this->assertEquals(2, TestModel::get("5F")->number);
    }

    public function testTransactionCommits(): void
    {
        TestModel::disableRegistry();
        $result = TestModel::transaction(function (TransactionalInterface $driver) {
            $this->assertTrue($driver->inTransaction());
            TestModel::update(["text" => "Z"], ["id" => "1B"]);
            return "done";
        });

        $this->assertEquals("done", $result);
        $this->assertEquals("Z", TestModel::get("1B")->text);
    }

    public function testTransactionRollsBack(): void
    {
        TestModel::disableRegistry();
        $driver = DriverRegistry::getInstance()->getDriver(TestDriver::ID);
        try {
            TestModel::transaction(function () {
                TestModel::update(["number" => 101], ["id" => "1B"]);
                $model = TestModel::get("2C");
                $model->text = "changed";
                $model->save();
                $model = new TestModel();
                $model->id = "new";
                $model->save();
                TestModel::query(new DeleteQuery(["id" => "3D"]));
                throw new RuntimeException("fail");
            });
            $this->fail("The transaction did not throw.");
        } catch (RuntimeException $e) {
            $this->assertEquals("fail", $e->getMessage());
        }

        $this->assertFalse($driver->inTransaction());
        $this->assertEquals(1, TestModel::get("1B")->number);
        $this->assertEquals("C", TestModel::get("2C")->text);
        $this->assertNull(TestModel::get("new"));
        $this->assertNotNull(TestModel::get("3D"));
    }

    public function testTransactionCannotBeNested(): void
    {
        $this->expectException(LogicException::class);
        TestModel::transaction(fn() => TestModel::transaction(fn() => null));
    }

    protected function tearDown(): void
    {
        TestModel::clearTestEntries();
    }
}
