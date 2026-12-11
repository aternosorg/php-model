<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\Driver;
use Aternos\Model\Driver\Features\SearchableInterface;
use Aternos\Model\Driver\Features\SearchCountableInterface;
use Aternos\Model\Search\Search;
use Aternos\Model\Search\SearchResult;

/**
 * Search driver that returns a fixed count and records how often it was asked
 */
class FakeSearchDriver extends Driver implements SearchableInterface, SearchCountableInterface
{
    /**
     * Number of search() and searchCount() calls
     *
     * @var int
     */
    public int $calls = 0;

    /**
     * Total count returned by search() and searchCount()
     *
     * @var int
     */
    protected int $count;

    /**
     * @param string $id
     * @param int $count
     */
    public function __construct(string $id, int $count)
    {
        $this->id = $id;
        $this->count = $count;
    }

    public function search(Search $search): SearchResult
    {
        $this->calls++;
        return new SearchResult()->setTotalCount($this->count);
    }

    public function searchCount(Search $search): int
    {
        $this->calls++;
        return $this->count;
    }
}
