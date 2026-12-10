<?php

namespace Aternos\Model\Query;

use InvalidArgumentException;

/**
 * Class UpdateField
 *
 * @package Aternos\Model\Query
 */
class UpdateField extends Field
{
    /**
     * Field key
     *
     * @var mixed|null
     */
    public mixed $value;

    /**
     * Whether the value is added to the current value of the field
     * instead of replacing it
     *
     * @var bool
     */
    protected bool $relative = false;

    /**
     * Create a field that adds a number to the current value of the field,
     * e.g. UpdateField::add("count", -5) results in `count` = `count` - 5
     *
     * @param string $key
     * @param int|float $amount
     * @return static
     */
    public static function add(string $key, int|float $amount): static
    {
        static::validateRelativeValue($amount);
        $field = new static($key, $amount);
        $field->relative = true;
        return $field;
    }

    /**
     * UpdateField constructor.
     *
     * @param string|null $key
     * @param mixed|null $value
     */
    public function __construct(?string $key = null, mixed $value = null)
    {
        parent::__construct($key);
        $this->value = $value;
    }

    /**
     * @param mixed|null $value
     * @return $this
     */
    public function setValue(mixed $value): UpdateField
    {
        if ($this->relative) {
            static::validateRelativeValue($value);
        }
        $this->value = $value;
        return $this;
    }

    /**
     * Whether the value is added to the current value of the field
     *
     * @return bool
     */
    public function isRelative(): bool
    {
        return $this->relative;
    }

    /**
     * @param mixed $value
     * @return void
     */
    public static function validateRelativeValue(mixed $value): void
    {
        if (!is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException("The value of a relative update field must be an int or a float, got " . get_debug_type($value) . ".");
        }
        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException("The value of a relative update field must be finite.");
        }
    }
}
