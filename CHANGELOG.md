# Changelog

## [6.0.0]

### Main breaking changes
#### save() and delete() throw instead of returning false
`ModelInterface::save()` and `ModelInterface::delete()` now return the model itself instead of a `bool`.
Errors are reported with the `ModelException` of the failing driver, which the drivers already threw before.
`save()` stops at the first driver that fails, as before.
`delete()` now also stops at the first driver that fails. Before, a driver returning `false` did not stop the following drivers.
Deleting a model that doesn't exist is no longer an error in any driver (the `TestDriver` returned `false` before).
Deleting a model without an id throws a `LogicException`.
```php
if (!$model->save()) {
    // handle error
}
```
has to be changed to
```php
try {
    $model->save();
} catch (\Aternos\Model\ModelException $e) {
    // handle error
}
```
Since both methods return the model, calls can be chained, e.g. `$model->save()->getId()`.

#### Driver interfaces
Custom drivers have to change the return type of `SavableInterface::save()` and `DeletableInterface::delete()`
from `bool` to `void` and throw a `ModelException` on errors instead of returning `false`.

### Changed
- Generated model ids use `Random\Randomizer` with a cryptographically secure engine instead of `rand()`, so they can't be guessed.
- `GenericModel::search()` and `GenericModel::searchCount()` stop at the first driver that answers successfully.
  Before, every searchable driver was queried and the result of the last successful one was used.
- The SQL generator no longer changes the operator of a `WhereCondition` with a `null` value.
  `=` and `!=` are still written as `IS` and `IS NOT` into the query, but the condition itself stays unchanged for other drivers.
- Tests also run on PHP 8.6.

## [3.0.0]

### Main breaking changes
#### ModelInterface ID type
The `ModelInterface` ID is now typed as `mixed`. Any model extending `GenericModel`
  have to change the type of the `$id` property to `mixed`:
```php
class MyModel extends GenericModel
{
    public $id;
}
```
has to be changed to
```php
class MyModel extends GenericModel
{
    public mixed $id;
}
```

#### QueryResult getter
The magic getter function of `QueryResult` was removed. They have to be accessed using the correct
array key (usually `[0]`).
```php
$queryResult = MyModel::select(["field" => "value"]);
$value = $queryResult->field;
```
has to be changed to
```php
$queryResult = MyModel::select(["field" => "value"]);
$value = $queryResult[0]?->field;
```

#### Dynamic properties
Dynamic properties are deprecated since PHP 8.2. Unknown fields are now stored in `BaseModel->$additionalFields`
and have to be accessed using the new `ModelInterface->getField(string $key): mixed` function.
```php
$queryResult = MyModel::select(fields: [(new \Aternos\Model\Query\SelectField("field"))->setAlias("alias")]);
$value = $queryResult[0]?->alias;
```
has to be changed to
```php
$queryResult = MyModel::select(fields: [(new \Aternos\Model\Query\SelectField("field"))->setAlias("alias")]);
$value = $queryResult[0]?->getField("alias");
```

### Changed
- Potentially breaking type changes/additions:
    - The `ModelInterface` ID is now typed as `mixed`. This also affects the
      `ModelInterface->getId(): mixed` and `ModelInterface->setId(mixed $id): static` methods.
    - `ModelInterface->setId(mixed $id): static` now returns `static` instead of `void`.
    - `ModelInterface::get(): ?static` now returns `null` if the model is not found 
       instead of `false`.
    - `ModelInterface::getIdField()` and `ModelInterface::getCacheTime()` are now static.
    - `ModelCollection` offset functions (from `ArrayAccess`) now have `mixed` types for all 
      arguments to follow the `ArrayAccess` interface.
    - `ModelRegistry->get(): ?ModelInterface` now returns `null` if the model is not found 
       instead of `false`.
    - `BaseModel->__construct(mixed $id)` now has the typed argument `mixed $id`.
    - `GenericModel::select()` and `GenericModel::update()` now have fully typed arguments.
    - `GenericModel->set()` now has the return type `QueryResult`.
    - All `Query` classes now have proper typing for their arguments and return types.
    - `GettableInterface->get(string $modelClass, mixed $id, ?ModelInterface $model = null): ?ModelInterface` only optionally
      applies data to a given model, usually it creates a new model using `ModelInterface::getModelFromData(array $rawData): ?static`
      It also returns `null` if the model is not found instead of `false`.
- `ModelRegistry->get(string $className, string $id): ?ModelInterface` now takes the class name
  as the first argument instead of the model name. This function is also generic and type hints
  the return type from the first argument.
- Fields that aren't defined in the model are no longer set as dynamic properties. They
  have to be retrieved using the new `ModelInterface->getField(string $key): mixed` function.
  
### Added
- `ModelCollection` and its children now have generic type hinting in phpdoc allowing for type
  hinting the model type in the collection.
- `GenericModel` now has the ability to define different `GenericModel::$variants` which are child
  classes of a basic model to separate different subtypes of a model. Each variant can different 
  `GenericModel::$filters` which are key value pairs that identify the type. Direct calls to get and 
  query functions will automatically filter the results to the correct variant. Calls to the shared
  parent model will return all variants but of the correct subtype.
- Added `CountField` and `GenericModel::count()` for easier count queries.
- Added `SumField` and `AverageField`.
- Added `GenericModel::reload(): static` to reload the model from the database.

### Removed
- Removed `SimpleModel`.
- Removed magic getter from `QueryResult`.