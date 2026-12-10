<?php

namespace Aternos\Model\Driver\Test;

use Aternos\Model\Driver\Driver;
use Aternos\Model\Driver\Features\CRUDAbleInterface;
use Aternos\Model\Driver\Features\CRUDQueryableInterface;
use Aternos\Model\Driver\Features\TransactionalInterface;
use Aternos\Model\ModelInterface;
use Aternos\Model\ModelRegistry;
use Aternos\Model\Query\Query;
use Aternos\Model\Query\QueryResult;
use Closure;
use LogicException;
use Throwable;

class TestDriver extends Driver implements CRUDAbleInterface, CRUDQueryableInterface, TransactionalInterface
{
    public const string ID = "test";
    protected string $id = self::ID;

    /**
     * @var TestTable[]
     */
    protected array $tables = [];

    /**
     * @var bool
     */
    protected bool $inTransaction = false;

    /**
     * @param array $tables
     * @return $this
     */
    public function addTables(array $tables): static
    {
        foreach ($tables as $name => $entries) {
            $this->addTable($name, $entries);
        }
        return $this;
    }

    /**
     * @param string $name
     * @param array $entries
     * @return $this
     */
    public function addTable(string $name, array $entries): static
    {
        $this->tables[$name] = new TestTable($name);
        $this->tables[$name]->addArrayEntries($entries);
        return $this;
    }

    /**
     * @param string $name
     * @return TestTable
     */
    public function getTable(string $name): TestTable
    {
        if (!isset($this->tables[$name])) {
            $this->tables[$name] = new TestTable($name);
        }
        return $this->tables[$name];
    }

    /**
     * @param string $tableName
     * @param array $entry
     * @return $this
     */
    public function addEntry(string $tableName, array $entry): static
    {
        $table = $this->getTable($tableName);
        $table->addEntry(new TestTableEntry($entry));
        return $this;
    }

    /**
     * @return $this
     */
    public function clearTables(): static
    {
        ModelRegistry::getInstance()->clearAll();
        $this->tables = [];
        return $this;
    }

    /**
     * @param string $tableName
     * @return $this
     */
    public function clearEntries(string $tableName): static
    {
        if (isset($this->tables[$tableName])) {
            $this->tables[$tableName]->clear();
        }
        return $this;
    }

    /**
     * @param ModelInterface $model
     * @return bool
     */
    public function delete(ModelInterface $model): bool
    {
        $table = $this->getTable($model::getName());
        $entry = $table->getById($model->getId(), $model::getIdField());
        if (!$entry) {
            return false;
        }
        $table->deleteEntry($entry);
        return true;
    }

    /**
     * @param class-string<ModelInterface> $modelClass
     * @param mixed $id
     * @param ModelInterface|null $model
     * @return ModelInterface|null
     */
    public function get(string $modelClass, mixed $id, ?ModelInterface $model = null): ?ModelInterface
    {
        $entry = $this->getTable($modelClass::getName())->getById($id, $modelClass::getIdField());
        if (!$entry) {
            return null;
        }
        if ($model) {
            return $entry->applyToModel($model);
        }
        return $modelClass::getModelFromData($entry->getData());
    }

    /**
     * @param ModelInterface $model
     * @return bool
     */
    public function save(ModelInterface $model): bool
    {
        $table = $this->getTable($model::getName());
        $entry = $table->getById($model->getId(), $model::getIdField());
        if (!$entry) {
            $table->addEntry(new TestTableEntry(get_object_vars($model)));
            return true;
        }
        $entry->applyFromModel($model);
        return true;
    }

    /**
     * @param Query $query
     * @return QueryResult
     */
    public function query(Query $query): QueryResult
    {
        $table = $this->getTable($query->modelClassName::getName());
        return $table->query($query);
    }

    /**
     * Run the callback in a transaction
     *
     * The tables are restored to their state before the transaction if the callback throws.
     * The model registry is not restored.
     *
     * @template T
     * @param Closure($this): T $callback receives the driver
     * @return T the return value of the callback
     * @throws LogicException if a transaction is already running
     * @throws Throwable anything the callback throws
     */
    public function transaction(Closure $callback): mixed
    {
        if ($this->inTransaction) {
            throw new LogicException("A transaction is already running, transactions can't be nested.");
        }

        $snapshot = [];
        foreach ($this->tables as $name => $table) {
            $snapshot[$name] = clone $table;
        }

        $this->inTransaction = true;
        try {
            return $callback($this);
        } catch (Throwable $e) {
            $this->tables = $snapshot;
            throw $e;
        } finally {
            $this->inTransaction = false;
        }
    }

    /**
     * @inheritDoc
     */
    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }
}
