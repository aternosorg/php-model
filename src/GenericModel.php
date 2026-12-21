<?php

namespace Aternos\Model;

use Aternos\Model\Driver\DriverInterface;
use Aternos\Model\Driver\DriverRegistry;
use Aternos\Model\Driver\DriverRegistryInterface;
use Aternos\Model\Driver\Features\CacheableInterface;
use Aternos\Model\Driver\Features\DeletableInterface;
use Aternos\Model\Driver\Features\DeleteQueryableInterface;
use Aternos\Model\Driver\Features\GettableInterface;
use Aternos\Model\Driver\Features\QueryableInterface;
use Aternos\Model\Driver\Features\SavableInterface;
use Aternos\Model\Driver\Features\SearchableInterface;
use Aternos\Model\Driver\Features\SearchCountableInterface;
use Aternos\Model\Driver\Features\SelectQueryableInterface;
use Aternos\Model\Driver\Features\TransactionalInterface;
use Aternos\Model\Driver\Features\UpdateQueryableInterface;
use Aternos\Model\Driver\Mysqli\Mysqli;
use Aternos\Model\Driver\Redis\Redis;
use Aternos\Model\Driver\Test\TestDriver;
use Aternos\Model\Query\Conjunction;
use Aternos\Model\Query\CountField;
use Aternos\Model\Query\DeleteQuery;
use Aternos\Model\Query\GroupField;
use Aternos\Model\Query\Limit;
use Aternos\Model\Query\MultiQueryResult;
use Aternos\Model\Query\Query;
use Aternos\Model\Query\QueryResult;
use Aternos\Model\Query\SelectQuery;
use Aternos\Model\Query\UpdateQuery;
use Aternos\Model\Query\WhereCondition;
use Aternos\Model\Query\WhereGroup;
use Aternos\Model\Search\Search;
use Aternos\Model\Search\SearchResult;
use BadMethodCallException;
use Closure;
use LogicException;
use Throwable;

/**
 * Class GenericModel
 *
 * Generic model using all drivers optionally, enable/disable them by
 * overwriting the protected static properties. Good start for small to
 * medium complexity.
 *
 * @package Aternos\Model
 */
abstract class GenericModel extends BaseModel
{
    /**
     * Should the model registry be used for this model
     *
     * @var bool
     */
    protected static bool $registry = true;

    /**
     * Is this model cacheable and if yes, for how long (seconds)
     *
     * @var ?int
     */
    protected static ?int $cache = null;

    /**
     * A list of variant child models filtered by static::$filters
     * Should also contain the default class with $filters = null
     * as fallback
     *
     * @var class-string<GenericModel>[]
     */
    protected static array $variants = [];

    /**
     * Key => value filters for the current variant class
     *
     * Are used to filter the variants array based on raw data
     * and also applied to get/select/update/delete
     *
     * @var array|null
     */
    protected static ?array $filters = null;

    /**
     * Driver IDs ordered for a regular get/select by ID
     *
     * Caches etc. first, database after that, search etc. at the end
     *
     * @var string[]
     */
    protected static array $drivers = [
        Redis::ID,
        Mysqli::ID
    ];

    /**
     * Driver IDs ordered for saving/updating
     *
     * Set this to null to use the reverse order of static::$drivers which implement SavableInterface
     *
     * @var string[]|null
     */
    protected static ?array $saveDrivers = null;

    /**
     * Driver IDs ordered for deleting
     *
     * Set this to null to use the reverse order of static::$drivers which implement DeletableInterface
     *
     * @var string[]|null
     */
    protected static ?array $deleteDrivers = null;

    /**
     * Return the cache time
     *
     * @return int
     */
    public static function getCacheTime(): int
    {
        return static::$cache ?: 0;
    }

    /**
     * Get the driver factory for the current model
     *
     * @return DriverRegistryInterface
     */
    protected static function getDriverRegistry(): DriverRegistryInterface
    {
        return DriverRegistry::getInstance();
    }

    /**
     * Get all gettable drivers from static::$drivers
     *
     * @return string[]
     */
    protected static function getGettableDrivers(): array
    {
        $drivers = [];
        foreach (static::$drivers as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, GettableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all select queryable drivers from static::$drivers
     *
     * @return string[]
     */
    protected static function getSelectQueryableDrivers(): array
    {
        $drivers = [];
        foreach (static::$drivers as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, SelectQueryableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all savable drivers from static::$saveDrivers or static::$drivers
     *
     * @return string[]
     */
    protected static function getSavableDrivers(): array
    {
        $drivers = [];
        foreach (static::$saveDrivers ?? array_reverse(static::$drivers) as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, SavableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all update queryable drivers from static::$saveDrivers or static::$drivers
     *
     * @return string[]
     */
    protected static function getUpdateQueryableDrivers(): array
    {
        $drivers = [];
        foreach (static::$saveDrivers ?? array_reverse(static::$drivers) as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, UpdateQueryableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all transactional drivers from static::$saveDrivers or static::$drivers
     *
     * @return string[]
     */
    protected static function getTransactionalDrivers(): array
    {
        $drivers = [];
        foreach (static::$saveDrivers ?? array_reverse(static::$drivers) as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, TransactionalInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all savable drivers from static::$deleteDrivers or static::$drivers
     *
     * @return string[]
     */
    protected static function getDeletableDrivers(): array
    {
        $drivers = [];
        foreach (static::$deleteDrivers ?? array_reverse(static::$drivers) as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, DeletableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all delete queryable drivers from static::$deleteDrivers or static::$drivers
     *
     * @return string[]
     */
    protected static function getDeleteQueryableDrivers(): array
    {
        $drivers = [];
        foreach (static::$deleteDrivers ?? array_reverse(static::$drivers) as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, DeleteQueryableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all searchable drivers from static::$drivers
     *
     * @return string[]
     */
    protected static function getSearchableDrivers(): array
    {
        $drivers = [];
        foreach (static::$drivers as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, SearchableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * Get all search-countable drivers from static::$drivers
     *
     * @return string[]
     */
    protected static function getSearchCountableDrivers(): array
    {
        $drivers = [];
        foreach (static::$drivers as $driver) {
            if (static::getDriverRegistry()->isDriverInstanceOf($driver, SearchCountableInterface::class)) {
                $drivers[] = $driver;
            }
        }
        return $drivers;
    }

    /**
     * @param array $rawData
     * @return bool
     */
    public static function matchesFilters(array $rawData): bool
    {
        if (static::$filters === null) {
            return true;
        }
        foreach (static::$filters as $key => $value) {
            if (!isset($rawData[$key])) {
                return false;
            }
            $dataValue = $rawData[$key];
            if (is_int($value) && !is_int($dataValue)) {
                $dataValue = (int)$dataValue;
            } elseif (is_float($value) && !is_float($dataValue)) {
                $dataValue = (float)$dataValue;
            }

            if ($value !== $dataValue) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array $rawData
     * @return class-string<static>|null
     */
    public static function getVariantForData(array $rawData): ?string
    {
        if (empty(static::$variants)) {
            return static::class;
        }

        foreach (static::$variants as $variantClass) {
            if (!is_subclass_of($variantClass, static::class) && $variantClass !== static::class) {
                continue;
            }
            if ($variantClass::matchesFilters($rawData)) {
                return $variantClass;
            }
        }
        return null;
    }

    /**
     * @param array $rawData
     * @return static|null
     */
    public static function getModelFromData(array $rawData): ?static
    {
        $variantClass = static::getVariantForData($rawData);
        if ($variantClass === null) {
            return null;
        }
        /** @var static $model */
        $model = new $variantClass();
        return $model->applyData($rawData);
    }

    /**
     * Disable the registry temporarily
     */
    public static function disableRegistry(): void
    {
        static::$registry = false;
    }

    /**
     * Enable the registry again/temporarily
     */
    public static function enableRegistry(): void
    {
        static::$registry = true;
    }

    /**
     * Check if the registry is enabled
     *
     * @return bool
     */
    public static function isRegistryEnabled(): bool
    {
        return static::$registry;
    }

    /**
     *
     *
     * @return void
     */
    public static function enableTestDriver(): void
    {
        static::$drivers = [TestDriver::ID];
        static::$saveDrivers = null;
        static::$deleteDrivers = null;
    }

    /**
     * @param array $entries
     * @return void
     */
    public static function addTestEntries(array $entries): void
    {
        foreach ($entries as $entry) {
            static::addTestEntry($entry);
        }
    }

    /**
     * @param array $entry
     * @return void
     */
    public static function addTestEntry(array $entry): void
    {
        static::enableTestDriver();
        /** @var TestDriver $driver */
        $driver = static::getDriverRegistry()->getDriver(TestDriver::ID);
        $driver->addEntry(static::getName(), $entry);
    }

    /**
     * @return void
     */
    public static function clearTestEntries(): void
    {
        static::enableTestDriver();
        /** @var TestDriver $driver */
        $driver = static::getDriverRegistry()->getDriver(TestDriver::ID);
        $driver->clearEntries(static::getName());
    }

    /**
     * Get a model by id
     *
     * @param string $id
     * @param bool $update always fetch from the database, even if item is cached in the registry.
     * @param bool $saveToRegistry save the resulting model to the registry (if enabled)
     * @return static|null
     * @throws ModelException
     */
    public static function get(string $id, bool $update = false, bool $saveToRegistry = true): ?static
    {
        $registry = ModelRegistry::getInstance();
        $driverRegistry = static::getDriverRegistry();

        // try to get the model from the registry
        if (static::$registry && !$update) {
            if ($registryModel = $registry->get(static::class, $id)) {
                if (!($registryModel instanceof static)) {
                    return null;
                }
                return $registryModel;
            }
        }

        $cacheDrivers = [];
        $model = null;
        foreach (static::getGettableDrivers() as $gettableDriver) {
            $driver = $driverRegistry->getDriver($gettableDriver);
            if ($update && $driver instanceof CacheableInterface) {
                $cacheDrivers[] = $driver;
                continue;
            }

            if ($model = $driver->get(static::class, $id)) {
                break;
            }

            if ($driver instanceof CacheableInterface) {
                $cacheDrivers[] = $driver;
            }
        }

        if (!$model) {
            return null;
        }

        if (static::$cache) {
            foreach ($cacheDrivers as $cacheDriver) {
                if ($cacheDriver instanceof SavableInterface) {
                    $cacheDriver->save($model);
                }
            }
        }

        if (static::$registry && $saveToRegistry) {
            $registry->save($model);
        }

        return $model;
    }

    /**
     * Query the model
     *
     * @param Query $query
     * @return QueryResult<static>
     * @noinspection PhpDocSignatureInspection
     */
    public static function query(Query $query): QueryResult
    {
        $query->modelClassName = static::class;

        if (static::$filters !== null && count(static::$filters) > 0) {
            $wrappedWhereGroup = new WhereGroup(conjunction: Conjunction::AND);
            foreach (static::$filters as $key => $value) {
                $wrappedWhereGroup->add(new WhereCondition($key, $value));
            }
            if ($query->getWhere()) {
                $wrappedWhereGroup->add($query->getWhere());
            }
            $query->where($wrappedWhereGroup);
        }

        if ($query instanceof SelectQuery) {
            $drivers = static::getSelectQueryableDrivers();
        } else if ($query instanceof UpdateQuery) {
            $drivers = static::getUpdateQueryableDrivers();
        } else if ($query instanceof DeleteQuery) {
            $drivers = static::getDeleteQueryableDrivers();
        } else {
            throw new BadMethodCallException("This is not a valid query (Select/Update/Delete).");
        }

        $result = false;
        $results = [];
        $lastException = null;
        foreach ($drivers as $queryableDriver) {
            /** @var QueryableInterface|DriverInterface $driver */
            $driver = static::getDriverRegistry()->getDriver($queryableDriver);
            try {
                $result = $driver->query($query);
                $result->setDriver($driver);

                if ($query instanceof SelectQuery) {
                    $lastException = null;
                    break;
                }

                $results[] = $result;
            } catch (ModelException $e) {
                $lastException = $e;
            }
        }

        if ($lastException !== null) {
            /** @var ModelException|null $lastException */
            throw $lastException;
        }

        if ($result === false) {
            throw new BadMethodCallException("You can't query the model if no queryable driver is available.");
        }

        if (static::$registry) {
            if ($query instanceof SelectQuery && $query->shouldSaveResultsToRegistry()) {
                foreach ($result as $model) {
                    if ($model->getId() === null) {
                        continue;
                    }
                    ModelRegistry::getInstance()->save($model);
                }
            }
        }

        if ($query instanceof SelectQuery || count($results) === 1) {
            return $result;
        } else {
            return new MultiQueryResult()->addQueryResults($results);
        }
    }

    /**
     * Shorter or more readable way to write a select query
     *
     * GenericModel::select("a"=>"b");
     *   which is the same as
     * GenericModel::query((new SelectQuery())->where("a"=>"b"));
     *
     * @param array|WhereCondition|WhereGroup|null $where
     * @param array|null $order
     * @param array|null $fields
     * @param array|int|Limit|null $limit
     * @param array|GroupField[]|string[]|null $group
     * @param bool $saveResultsToRegistry Whether results of this query should be saved in the model registry.
     * @return QueryResult<static>
     * @throws ModelException
     * @noinspection PhpDocSignatureInspection
     */
    public static function select(null|WhereCondition|array|WhereGroup $where = null,
                                  null|array                           $order = null,
                                  null|array                           $fields = null,
                                  null|Limit|array|int                 $limit = null,
                                  null|array                           $group = null,
                                  bool                                 $saveResultsToRegistry = true): QueryResult
    {
        return static::query(new SelectQuery($where, $order, $fields, $limit, $group, $saveResultsToRegistry));
    }

    /**
     * @param WhereCondition|array|WhereGroup|null $where
     * @return int
     * @throws ModelException
     */
    public static function count(null|WhereCondition|array|WhereGroup $where = null): int
    {
        $result = static::select(where: $where, fields: [new CountField()]);
        if (count($result) === 0) {
            return 0;
        }
        return $result[0]->getField(CountField::COUNT_FIELD);
    }

    /**
     * Shorter or more readable way to write an update query
     *
     * @param array|null $fields
     * @param array|null|WhereCondition|WhereGroup $where
     * @param array|null $order
     * @param array|int|Limit|null $limit
     * @return QueryResult<static>
     * @noinspection PhpDocSignatureInspection
     */
    public static function update(null|array                           $fields = null,
                                  null|array|WhereCondition|WhereGroup $where = null,
                                  null|array                           $order = null,
                                  null|array|int|Limit                 $limit = null): QueryResult
    {
        return static::query(new UpdateQuery($fields, $where, $order, $limit));
    }

    /**
     * Run the callback in a transaction of the first transactional driver of this model
     *
     * Only the writes to that driver are part of the transaction. Other drivers
     * (e.g. caches) and the model registry are not rolled back, so the callback
     * should only write with queries (update/delete) to models stored by that driver.
     * See TransactionalInterface::transaction() for details.
     *
     * @template T
     * @param Closure(TransactionalInterface): T $callback receives the driver
     * @return T the return value of the callback
     * @throws BadMethodCallException if the model has no transactional driver
     * @throws LogicException if a transaction is already running
     * @throws Throwable anything the callback throws
     */
    public static function transaction(Closure $callback): mixed
    {
        $drivers = static::getTransactionalDrivers();
        if (count($drivers) === 0) {
            throw new BadMethodCallException("You can't run a transaction if no transactional driver is available.");
        }

        /** @var TransactionalInterface $driver */
        $driver = static::getDriverRegistry()->getDriver($drivers[0]);
        return $driver->transaction($callback);
    }

    /**
     * @throws ModelException
     */
    public function reload(): static
    {
        $driverRegistry = static::getDriverRegistry();

        $cacheDrivers = [];
        foreach (static::getGettableDrivers() as $gettableDriver) {
            $driver = $driverRegistry->getDriver($gettableDriver);
            if ($driver instanceof CacheableInterface) {
                $cacheDrivers[] = $driver;
                continue;
            }

            if ($driver->get(static::class, $this->getId(), $this)) {
                break;
            }
        }

        if (static::$cache) {
            foreach ($cacheDrivers as $cacheDriver) {
                if ($cacheDriver instanceof SavableInterface) {
                    $cacheDriver->save($this);
                }
            }
        }

        return $this;
    }

    /**
     * Save the model changes
     *
     * Saves to all savable drivers in order and stops at the first driver that fails.
     *
     * @param bool $saveToRegistry save the model to the registry (if enabled)
     * @return $this
     * @throws ModelException if a driver could not save the model
     */
    public function save(bool $saveToRegistry = true): static
    {
        // new model, generate id and save in registry
        if (!$this->getId()) {
            $this->generateId();

            if (static::$registry && $saveToRegistry) {
                ModelRegistry::getInstance()->save($this);
            }
        }

        foreach (static::getSavableDrivers() as $savableDriver) {
            /** @var SavableInterface $driver */
            $driver = static::getDriverRegistry()->getDriver($savableDriver);
            $driver->save($this);
        }

        return $this;
    }

    /**
     * Delete the model
     *
     * Deletes from all deletable drivers in order and stops at the first driver that fails.
     * Deleting a model that doesn't exist is not an error.
     *
     * @return $this
     * @throws LogicException if the model has no id
     * @throws ModelException if a driver could not delete the model
     */
    public function delete(): static
    {
        if ($this->getId() === null) {
            throw new LogicException("Can't delete a model of '" . static::getName() . "' without an id.");
        }

        foreach (static::getDeletableDrivers() as $deletableDriver) {
            /** @var DeletableInterface $driver */
            $driver = static::getDriverRegistry()->getDriver($deletableDriver);
            $driver->delete($this);
        }

        // delete in registry
        if (static::$registry) {
            ModelRegistry::getInstance()->delete($this);
        }

        return $this;
    }

    /**
     * Set multiple fields declared by data on the model
     *
     * Directly updates the database, can be used for
     * partial updates without rewriting the whole
     * dataset
     *
     * @param array $data
     * @return QueryResult<static>
     * @noinspection PhpDocSignatureInspection
     */
    public function set(array $data): QueryResult
    {
        foreach ($data as $key => $value) {
            $this->{$key} = $value;
        }

        return static::update($data, [static::$idField => $this->{static::$idField}]);
    }

    /**
     * Search the model
     *
     * @param Search $search
     * @return SearchResult<static>
     * @throws ModelException
     */
    public static function search(Search $search): SearchResult
    {
        $search->setModelClassName(static::class);

        $result = false;
        $lastException = null;
        foreach (static::getSearchableDrivers() as $searchableDriver) {
            /** @var SearchableInterface $driver */
            $driver = static::getDriverRegistry()->getDriver($searchableDriver);
            try {
                $result = $driver->search($search);
                $lastException = null;
                break;
            } catch (ModelException $e) {
                $lastException = $e;
            }
        }

        if ($lastException !== null) {
            /** @var ModelException|null $lastException */
            throw $lastException;
        }

        if ($result === false) {
            throw new BadMethodCallException("You can't search the model if no searchable driver is available.");
        }

        if (static::$registry) {
            if (count($result) > 0) {
                foreach ($result as $model) {
                    if ($model->getId() === null) {
                        continue;
                    }
                    ModelRegistry::getInstance()->save($model);
                }
            }
        }

        return $result;
    }

    /**
     * Count how many instances of the model match this search
     *
     * @param Search $search
     * @return int
     */
    public static function searchCount(Search $search): int
    {
        $search->setModelClassName(static::class);

        $result = false;
        $lastException = null;
        foreach (static::getSearchCountableDrivers() as $searchableDriver) {
            /** @var SearchCountableInterface $driver */
            $driver = static::getDriverRegistry()->getDriver($searchableDriver);
            try {
                $result = $driver->searchCount($search);
                $lastException = null;
                break;
            } catch (ModelException $e) {
                $lastException = $e;
            }
        }

        if ($lastException !== null) {
            /** @var ModelException|null $lastException */
            throw $lastException;
        }

        if ($result === false) {
            throw new BadMethodCallException("You can't search the model if no search-countable driver is available.");
        }

        return $result;
    }
}
