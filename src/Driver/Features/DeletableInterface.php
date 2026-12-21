<?php

namespace Aternos\Model\Driver\Features;

use Aternos\Model\ModelException;
use Aternos\Model\ModelInterface;

/**
 * Interface DeletableInterface
 *
 * @package Aternos\Model\Driver\Features
 */
interface DeletableInterface
{
    /**
     * Delete the model
     *
     * Deleting a model that doesn't exist in the driver is not an error.
     *
     * @param ModelInterface $model
     * @return void
     * @throws ModelException if the model could not be deleted
     */
    public function delete(ModelInterface $model): void;
}