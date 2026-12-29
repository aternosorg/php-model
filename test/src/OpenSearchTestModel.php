<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\GenericModel;

/**
 * Model that is only created as {@see OpenSearchVariantTestModel}
 */
class OpenSearchTestModel extends GenericModel
{
    protected static array $variants = [
        OpenSearchVariantTestModel::class,
    ];

    public mixed $id;
    public ?string $type = null;

    /**
     * @inheritDoc
     */
    public static function getName(): string
    {
        return "opensearch_test";
    }
}
