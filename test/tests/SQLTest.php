<?php

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Query\AggregateFunction;
use Aternos\Model\Query\Conjunction;
use Aternos\Model\Query\DeleteQuery;
use Aternos\Model\Query\Generator\SQL;
use Aternos\Model\Query\Limit;
use Aternos\Model\Query\SelectField;
use Aternos\Model\Query\SelectQuery;
use Aternos\Model\Query\UpdateField;
use Aternos\Model\Query\UpdateQuery;
use Aternos\Model\Query\WhereCondition;
use Aternos\Model\Query\WhereGroup;
use Aternos\Model\Test\Src\TestModel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SQLTest extends TestCase
{
    protected SQL $sql;

    protected function setUp(): void
    {
        $this->sql = new SQL("addslashes");
    }

    public function testSelect()
    {
        $query = new SelectQuery();
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test`", $this->sql->generate($query));
    }

    public function testSelectEmptyWhere()
    {
        $query = new SelectQuery(
            new WhereGroup(),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test`", $this->sql->generate($query));
    }

    public function testSelectWhereCondition()
    {
        $query = new SelectQuery(
            new WhereCondition('text', 'value'),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`text` = 'value')", $this->sql->generate($query));
    }

    public function testSelectWhereConditionNumber()
    {
        $query = new SelectQuery(
            new WhereCondition('number', 1),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` = 1)", $this->sql->generate($query));
    }

    public function testSelectWhereConditionFloat()
    {
        $query = new SelectQuery(
            new WhereCondition('number', 1.5),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` = 1.5)", $this->sql->generate($query));
    }

    public function testSelectWhereConditionOperator()
    {
        $query = new SelectQuery(
            new WhereCondition('text', 'value', '!='),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`text` != 'value')", $this->sql->generate($query));
    }

    public function testSelectWhereConditionNull()
    {
        $query = new SelectQuery(
            new WhereCondition('text', null),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`text` IS NULL)", $this->sql->generate($query));
    }

    public function testSelectWhereConditionNotNull()
    {
        $query = new SelectQuery(
            new WhereCondition('text', null, '!='),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`text` IS NOT NULL)", $this->sql->generate($query));
    }

    public function testWhereConditionNullKeepsOperator()
    {
        $equals = new WhereCondition('text', null);
        $notEquals = new WhereCondition('number', null, '!=');
        $query = new SelectQuery(new WhereGroup([$equals, $notEquals]));
        $query->modelClassName = TestModel::class;

        $this->sql->generate($query);

        $this->assertEquals("=", $equals->operator);
        $this->assertEquals("!=", $notEquals->operator);
    }

    public function testSelectWhereConditionIN()
    {
        $query = new SelectQuery(
            new WhereCondition('number', [1.5, 5, "a", ["b", "c", "d"]], 'IN'),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` IN (1.5, 5, 'a', ('b', 'c', 'd')))", $this->sql->generate($query));
    }

    public function testSelectWhereArray()
    {
        $query = new SelectQuery([
            'number' => 1,
            'text' => 'value',
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` = 1 AND `text` = 'value')", $this->sql->generate($query));
    }

    public function testSelectWhereArrayOperator()
    {
        $query = new SelectQuery([
            ['number', 0.5],
            ['number', '<', 1],
            'text' => 'value',
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` = 0.5 AND `number` < 1 AND `text` = 'value')", $this->sql->generate($query));
    }

    public function testSelectWhereGroup()
    {
        $query = new SelectQuery(
            new WhereGroup([
                new WhereCondition('number', 1, '<'),
                new WhereCondition('number', 0, '>'),
            ]),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` < 1 AND `number` > 0)", $this->sql->generate($query));
    }

    public function testSelectWhereGroupOR()
    {
        $query = new SelectQuery(
            new WhereGroup([
                new WhereCondition('number', 1, '>'),
                new WhereCondition('number', 0, '<'),
            ], Conjunction::OR),
        );
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` WHERE (`number` > 1 OR `number` < 0)", $this->sql->generate($query));
    }

    public function testSelectSingleField()
    {
        $query = new SelectQuery(fields: ['text']);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT `text` FROM `test`", $this->sql->generate($query));
    }

    public function testSelectSelectFields()
    {
        $query = new SelectQuery(fields: ['text', 'number']);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT `text`, `number` FROM `test`", $this->sql->generate($query));
    }

    public function testSelectOrder()
    {
        $query = new SelectQuery(order: [
            'number' => 'ASC',
            'text' => 'DESC',
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` ORDER BY `number` ASC, `text` DESC", $this->sql->generate($query));
    }

    public function testSelectCount()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::COUNT),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT COUNT(`number`) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectCountStar()
    {
        $query = new SelectQuery(fields: [
            new SelectField('*')->setFunction(AggregateFunction::COUNT),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT COUNT(*) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectSum()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::SUM),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT SUM(`number`) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectSumAs()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::SUM)->setAlias('sum'),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT SUM(`number`) AS `sum` FROM `test`", $this->sql->generate($query));
    }

    public function testSelectAVG()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::AVERAGE),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT AVG(`number`) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectMin()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::MIN),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT MIN(`number`) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectMinAs()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::MIN)->setAlias('minNumber'),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT MIN(`number`) AS `minNumber` FROM `test`", $this->sql->generate($query));
    }

    public function testSelectMax()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::MAX),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT MAX(`number`) FROM `test`", $this->sql->generate($query));
    }

    public function testSelectMaxAs()
    {
        $query = new SelectQuery(fields: [
            new SelectField('number')->setFunction(AggregateFunction::MAX)->setAlias('maxNumber'),
        ]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT MAX(`number`) AS `maxNumber` FROM `test`", $this->sql->generate($query));
    }

    public function testSelectLimitNumber()
    {
        $query = new SelectQuery(limit:100);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` LIMIT 0, 100", $this->sql->generate($query));
    }

    public function testSelectLimitArray()
    {
        $query = new SelectQuery(limit:[5, 100]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` LIMIT 5, 100", $this->sql->generate($query));
    }

    public function testSelectLimit()
    {
        $query = new SelectQuery(limit:new Limit(100, 5));
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` LIMIT 5, 100", $this->sql->generate($query));
    }

    public function testSelectGroup()
    {
        $query = new SelectQuery(group:['number', 'text']);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT * FROM `test` GROUP BY `number`, `text`", $this->sql->generate($query));
    }

    public function testSelectDistinct()
    {
        $query = new SelectQuery()->distinct();
        $query->modelClassName = TestModel::class;

        $this->assertEquals("SELECT DISTINCT * FROM `test`", $this->sql->generate($query));
    }

    public function testDelete()
    {
        $query = new DeleteQuery();
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("DELETE FROM `test`", $this->sql->generate($query));
    }

    public function testDeleteLimit()
    {
        $query = new DeleteQuery(limit: 100);
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("DELETE FROM `test` LIMIT 100", $this->sql->generate($query));
    }

    public function testUpdate()
    {
        $query = new UpdateQuery(['text' => 'value']);
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("UPDATE `test` SET `text` = 'value'", $this->sql->generate($query));
    }

    public function testUpdateRelativeAdd()
    {
        $query = new UpdateQuery([UpdateField::add("number", 5)], ["id" => "1"]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("UPDATE `test` SET `number` = `number` + 5 WHERE (`id` = '1')", $this->sql->generate($query));
    }

    public function testUpdateRelativeSubtract()
    {
        $query = new UpdateQuery([UpdateField::add("number", -5)], ["id" => "1", ["number", ">=", 5]]);
        $query->modelClassName = TestModel::class;

        $this->assertEquals("UPDATE `test` SET `number` = `number` - 5 WHERE (`id` = '1' AND `number` >= 5)", $this->sql->generate($query));
    }

    public function testUpdateRelativeFloat()
    {
        $query = new UpdateQuery([UpdateField::add("number", -1.5)]);
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("UPDATE `test` SET `number` = `number` - 1.5", $this->sql->generate($query));
    }

    public function testUpdateRelativeIntMin()
    {
        $query = new UpdateQuery([UpdateField::add("number", PHP_INT_MIN)]);
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("UPDATE `test` SET `number` = `number` + " . PHP_INT_MIN, $this->sql->generate($query));
    }

    public function testUpdateRelativeAndLiteral()
    {
        $query = new UpdateQuery(["text" => "value", UpdateField::add("number", 1)]);
        $query->modelClassName = TestModel::class;

        /** @noinspection SqlWithoutWhere */
        $this->assertEquals("UPDATE `test` SET `text` = 'value', `number` = `number` + 1", $this->sql->generate($query));
    }

    public function testUpdateLiteralNumberIsNotRelative()
    {
        $field = new UpdateField("number", 5);
        $this->assertFalse($field->isRelative());
        $this->assertTrue(UpdateField::add("number", 5)->isRelative());
    }

    public function testUpdateRelativeRejectsNonFinite()
    {
        $this->expectException(InvalidArgumentException::class);
        UpdateField::add("number", INF);
    }

    public function testUpdateRelativeSetValueRejectsString()
    {
        $field = UpdateField::add("number", 1);
        $this->expectException(InvalidArgumentException::class);
        $field->setValue("1; DROP TABLE test");
    }

    public function testUpdateRelativeGenerateRejectsString()
    {
        $field = UpdateField::add("number", 1);
        $field->value = "`id`";
        $query = new UpdateQuery([$field]);
        $query->modelClassName = TestModel::class;

        $this->expectException(InvalidArgumentException::class);
        $this->sql->generate($query);
    }
}
