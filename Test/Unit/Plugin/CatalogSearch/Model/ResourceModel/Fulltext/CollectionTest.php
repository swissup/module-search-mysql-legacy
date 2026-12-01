<?php
declare(strict_types=1);

namespace Swissup\SearchMysqlLegacy\Test\Unit\Plugin\CatalogSearch\Model\ResourceModel\Fulltext;

use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection as FulltextCollection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Search\EngineResolverInterface;
use PHPUnit\Framework\TestCase;
use Swissup\SearchMysqlLegacy\Plugin\CatalogSearch\Model\ResourceModel\Fulltext\Collection;

class CollectionTest extends TestCase
{
    /**
     * @param string $storedEngine value of catalog/search/engine in core_config_data
     * @param string $resolvedEngine what EngineResolver actually serves the request with
     * @param int $pageSize
     * @return bool whether the plugin applied pagination
     */
    private function isPaginated(string $storedEngine, string $resolvedEngine, int $pageSize = 12): bool
    {
        $limited = false;

        $select = $this->createMock(Select::class);
        $select->method('limitPage')->willReturnCallback(
            function () use (&$limited) {
                $limited = true;
                return null;
            }
        );

        $subject = $this->createMock(FulltextCollection::class);
        $subject->method('getCurPage')->willReturn(1);
        $subject->method('getPageSize')->willReturn($pageSize);
        $subject->method('getSelect')->willReturn($select);

        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($storedEngine);

        $engineResolver = $this->createMock(EngineResolverInterface::class);
        $engineResolver->method('getCurrentSearchEngine')->willReturn($resolvedEngine);

        (new Collection($scopeConfig, $engineResolver))->before_loadEntities($subject);

        return $limited;
    }

    public function testPaginationIsAppliedWhenThisEngineIsResolved(): void
    {
        $this->assertTrue($this->isPaginated('lmysql', 'lmysql'));
    }

    public function testPaginationIsAppliedForTheLegacyMysqlEngineName(): void
    {
        $this->assertTrue($this->isPaginated('mysql', 'mysql'));
    }

    /**
     * EngineResolver falls back to the module's defaultEngine when the stored
     * catalog/search/engine value names an engine that is no longer installed,
     * so the stored value and the engine serving the request disagree.
     */
    public function testPaginationFollowsTheResolvedEngineNotTheStoredValue(): void
    {
        $this->assertTrue(
            $this->isPaginated('elasticsearch7', 'lmysql'),
            'lmysql serves the request although core_config_data still says elasticsearch7.'
        );
    }

    public function testPaginationIsNotAppliedWhenAnotherEngineIsResolved(): void
    {
        $this->assertFalse($this->isPaginated('lmysql', 'opensearch'));
    }

    public function testPaginationIsNotAppliedWithoutAPageSize(): void
    {
        $this->assertFalse($this->isPaginated('lmysql', 'lmysql', 0));
    }

    public function testArgumentsArePassedThrough(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('opensearch');

        $engineResolver = $this->createMock(EngineResolverInterface::class);
        $engineResolver->method('getCurrentSearchEngine')->willReturn('opensearch');

        $subject = $this->createMock(FulltextCollection::class);
        $subject->method('getPageSize')->willReturn(0);

        $this->assertSame(
            [true, true],
            (new Collection($scopeConfig, $engineResolver))->before_loadEntities($subject, true, true)
        );
    }
}
