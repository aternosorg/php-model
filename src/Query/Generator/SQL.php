<?php

namespace Aternos\Model\Query\Generator;

use Aternos\Model\Query\{AggregateFunction,
    Conjunction,
    DeleteQuery,
    Direction,
    OrderField,
    Query,
    SelectField,
    SelectQuery,
    UpdateField,
    UpdateQuery,
    WhereCondition,
    WhereGroup};

/**
 * Class SQL
 *
 * @package Aternos\Model\Query\Generator
 */
class SQL implements QueryGeneratorInterface
{
    /**
     * Enclose strings in query with this character
     *
     * @var string
     */
    public string $stringEnclosure = "'";

    /**
     * Enclose tables in query with this character
     *
     * @var string
     */
    public string $tableEnclosure = "`";

    /**
     * Enclose columns in query with this character
     *
     * @var string
     */
    public string $columnEnclosure = "`";

    /**
     * Callback function to escape values
     *
     * @var callable|string
     * @noinspection SpellCheckingInspection
     */
    public $escapeFunction = "addslashes";

    /**
     * SQL constructor.
     *
     * @param callable $escapeFunction
     */
    public function __construct(callable $escapeFunction)
    {
        $this->escapeFunction = $escapeFunction;
    }

    /**
     * Generate a query string from a Query object
     *
     * @param Query $query
     * @return string
     */
    public function generate(Query $query): string
    {
        $queryString = "";
        if ($query instanceof SelectQuery) {
            $queryString .= "SELECT";

            if ($query->isDistinct()) {
                $queryString .= " DISTINCT";
            }

            if ($query->getFields()) {
                $queryString .= " " . $this->generateFields($query);
            } else {
                $queryString .= " *";
            }

            $queryString .= " FROM " . $this->tableEnclosure . $query->modelClassName::getName() . $this->tableEnclosure;
        } else if ($query instanceof UpdateQuery) {
            $queryString .= "UPDATE " . $this->tableEnclosure . $query->modelClassName::getName() . $this->tableEnclosure . " SET";
            $queryString .= " " . $this->generateFields($query);
        } else if ($query instanceof DeleteQuery) {
            $queryString .= "DELETE FROM " . $this->tableEnclosure . $query->modelClassName::getName() . $this->tableEnclosure;
        }

        if ($query->getWhere()) {
            $queryString .= " WHERE " . $this->generateWhere($query);
        }

        $queryString .= $this->generateGroup($query);

        if ($query->getOrder()) {
            $queryString .= " " . $this->generateOrder($query);
        }

        if ($limit = $query->getLimit()) {
            if ($query instanceof UpdateQuery || $query instanceof DeleteQuery) {
                $queryString .= " LIMIT " . $limit->length;
            } else {
                $queryString .= " LIMIT " . $limit->start . ", " . $limit->length;
            }
        }

        return $queryString;
    }

    /**
     * Generate query from where conditions and groups
     *
     * @param Query $query
     * @param WhereCondition|WhereGroup|null $where
     * @return string
     */
    private function generateWhere(Query $query, WhereCondition|WhereGroup|null $where = null): string
    {
        if (!$where) {
            $where = $query->getWhere();
        }
        if ($where instanceof WhereCondition) {
            // NULL can't be compared with = or !=, but the condition must stay unchanged for other drivers
            $operator = $where->operator;
            if ($where->value === null) {
                if ($operator === "=") {
                    $operator = "IS";
                } elseif ($operator === "!=") {
                    $operator = "IS NOT";
                }
            }

            $value = $where->value;
            if (!$where->valueRaw) {
                $value = $this->generateValue($value);
            }

            $field = $where->field;
            if (!$where->fieldRaw) {
                $field = $this->columnEnclosure . $field . $this->columnEnclosure;
            }

            return $field . " " . $operator . " " . $value;
        } elseif ($where instanceof WhereGroup) {
            $conjunction = match ($where->conjunction) {
                Conjunction::AND => " AND ",
                Conjunction::OR => " OR "
            };

            $whereStrings = [];
            foreach ($where as $wherePart) {
                $whereStrings[] = $this->generateWhere($query, $wherePart);
            }

            return "(" . implode($conjunction, $whereStrings) . ")";
        }

        return "";
    }

    /**
     * Generate query from order field definitions
     *
     * @param Query $query
     * @return string
     */
    private function generateOrder(Query $query): string
    {
        $orderFields = $query->getOrder();

        $return = "ORDER BY";

        $formattedOrderFields = [];
        foreach ($orderFields as $orderField) {
            /** @var OrderField $orderField */
            $direction = match ($orderField->direction) {
                Direction::ASCENDING => "ASC",
                Direction::DESCENDING => "DESC"
            };

            if ($orderField->raw) {
                $formattedOrderFields[] = $orderField->field . " " . $direction;
            } else {
                $formattedOrderFields[] = $this->columnEnclosure . $orderField->field . $this->columnEnclosure . " " . $direction;
            }

        }

        $return .= " " . implode(", ", $formattedOrderFields);

        return $return;
    }

    /**
     * Generate fields for select or update queries
     *
     * @param Query $query
     * @return string
     */
    private function generateFields(Query $query): string
    {
        $fields = $query->getFields();

        $fieldStrings = [];
        foreach ($fields as $field) {
            if ($field instanceof SelectField) {
                if ($field->raw === true) {
                    $fieldStrings[] = $field->key;
                } else {
                    $fieldString = match($field->function) {
                        AggregateFunction::COUNT => "COUNT(",
                        AggregateFunction::SUM => "SUM(",
                        AggregateFunction::AVERAGE => "AVG(",
                        AggregateFunction::MIN => "MIN(",
                        AggregateFunction::MAX => "MAX(",
                        default => ""
                    };

                    if ($field->key !== "*") {
                        $fieldString .= $this->columnEnclosure . $field->key . $this->columnEnclosure;
                    } else {
                        $fieldString .= $field->key;
                    }

                    if ($field->function !== null) {
                        $fieldString .= ")";
                    }

                    if ($field->alias !== null) {
                        $fieldString .= " AS " . $this->columnEnclosure . $field->alias . $this->columnEnclosure;
                    }
                    $fieldStrings[] = $fieldString;
                }

            } else if ($field instanceof UpdateField) {
                $column = $this->columnEnclosure . $field->key . $this->columnEnclosure;
                if ($field->isRelative()) {
                    $fieldStrings[] = $column . " = " . $column . $this->generateRelativeValue($field->value);
                } else {
                    $fieldStrings[] = $column . " = " . $this->generateValue($field->value);
                }
            }
        }

        return implode(", ", $fieldStrings);
    }

    /**
     * @param Query $query
     * @return string
     */
    protected function generateGroup(Query $query): string
    {
        if (!$query instanceof SelectQuery || $query->getGroup() === null || count($query->getGroup()) === 0) {
            return "";
        }

        $groupFieldStrings = [];
        foreach ($query->getGroup() as $groupField) {
            $groupFieldStrings[] = $this->columnEnclosure . $groupField->key . $this->columnEnclosure;
        }

        return " GROUP BY " . implode(", ", $groupFieldStrings);
    }

    /**
     * Generate the operator and number added to a column by a relative update field
     *
     * @param mixed $value
     * @return string
     */
    protected function generateRelativeValue(mixed $value): string
    {
        UpdateField::validateRelativeValue($value);

        if ($value < 0 && $value !== PHP_INT_MIN) {
            return " - " . -$value;
        }
        return " + " . $value;
    }

    /**
     * Generate value for where ore field usage
     *
     * @param float|int|string|array|null $value
     * @return string
     */
    private function generateValue(float|int|string|null|array $value): string
    {
        if (is_array($value)) {
            $values = [];
            foreach ($value as $v) {
                $values[] = $this->generateValue($v);
            }
            return "(" . implode(", ", $values) . ")";
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_null($value)) {
            return "NULL";
        }

        $value = ($this->escapeFunction)($value);

        return $this->stringEnclosure . $value . $this->stringEnclosure;
    }
}
