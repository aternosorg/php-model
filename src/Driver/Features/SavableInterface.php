<?php

namespace Aternos\Model\Driver\Features;

use Aternos\Model\ModelException;
use Aternos\Model\ModelInterface;

/**
 * Interface Savable
 *
 * @package Aternos\Model\Driver\Features
 */
interface SavableInterface extends DriverFeatureInterface
{
    /**
     * Save the model
     *
     * @param ModelInterface $model
     * @return void
     * @throws ModelException if the model could not be saved
     */
    public function save(ModelInterface $model): void;
}