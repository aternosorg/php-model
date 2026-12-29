<?php

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Search\Search;
use Aternos\Model\Search\SearchResult;
use Aternos\Model\Test\Src\FakeOpenSearch;
use Aternos\Model\Test\Src\OpenSearchTestModel;
use Aternos\Model\Test\Src\OpenSearchVariantTestModel;
use PHPUnit\Framework\TestCase;

class OpenSearchTest extends TestCase
{
    public function testSearchCreatesModelsFromData(): void
    {
        $result = $this->searchWithHit("test-id", OpenSearchVariantTestModel::TYPE);

        $this->assertCount(1, $result);
        $model = $result[0];
        $this->assertInstanceOf(OpenSearchVariantTestModel::class, $model);
        $this->assertSame("test-id", $model->getId());
        $this->assertSame(OpenSearchVariantTestModel::TYPE, $model->type);
    }

    public function testSearchSkipsHitsWithoutMatchingVariant(): void
    {
        $result = $this->searchWithHit("test-id", "unknown");

        $this->assertCount(0, $result);
    }

    /**
     * Search with a driver that finds exactly one document
     *
     * @param string $id
     * @param string $type
     * @return SearchResult
     */
    protected function searchWithHit(string $id, string $type): SearchResult
    {
        $hit = (object)[
            "_id" => $id,
            "_source" => (object)["type" => $type],
        ];
        $driver = new FakeOpenSearch((object)[
            "hits" => (object)["hits" => [$hit]],
        ]);

        return $driver->search(new Search()->setModelClassName(OpenSearchTestModel::class));
    }
}
