<?php
declare(strict_types=1);

namespace Swissup\SearchMysqlLegacy\Test\Unit\Model\Search\FilterMapper;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql as PdoMysql;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use Magento\Framework\Search\Adapter\Mysql\ConditionManager;
use Magento\Framework\Search\Request\Filter\Term;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Swissup\SearchMysqlLegacy\Model\Adapter\Mysql\Filter\AliasResolver;
use Swissup\SearchMysqlLegacy\Model\Search\FilterMapper\CustomAttributeFilter;
use Swissup\SearchMysqlLegacy\Model\Search\FilterMapper\VisibilityFilter;

/**
 * The derived table both filters join must stay valid under ONLY_FULL_GROUP_BY
 * and must not collapse rows that differ by source_id, because the stock status
 * join downstream matches cataloginventory_stock_status.product_id on it.
 */
class EavIndexDerivedTableTest extends TestCase
{
    private function createResource(): ResourceConnection
    {
        $connection = $this->createMock(PdoMysql::class);
        $connection->method('quoteIdentifier')->willReturnCallback(
            fn ($value) => is_string($value) ? '`' . str_replace('.', '`.`', $value) . '`' : $value
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return $resource;
    }

    private function createConditionManager(): ConditionManager
    {
        $conditionManager = $this->createMock(ConditionManager::class);
        $conditionManager->method('generateCondition')->willReturnCallback(
            fn ($field, $operator, $value) => sprintf('%s %s %s', $field, $operator, is_array($value) ? '(?)' : $value)
        );
        $conditionManager->method('combineQueries')->willReturnCallback(
            fn (array $queries, $operator) => implode(' ' . $operator . ' ', array_filter($queries, 'strlen'))
        );

        return $conditionManager;
    }

    private function createStoreManager(): StoreManagerInterface
    {
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return $storeManager;
    }

    private function createEavConfig(int $attributeId): EavConfig
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getId')->willReturn($attributeId);

        $eavConfig = $this->createMock(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturn($attribute);

        return $eavConfig;
    }

    private function createBaseSelect(): Select
    {
        $select = new Select($this->createMock(PdoMysql::class), $this->createMock(SelectRenderer::class));
        $select->from(['search_index' => 'catalogsearch_fulltext'], ['entity_id']);

        return $select;
    }

    private function derivedTable(Select $select, string $alias): string
    {
        $from = $select->getPart(Select::FROM);
        $this->assertArrayHasKey($alias, $from, 'The filter did not join its derived table.');

        return (string) $from[$alias]['tableName'];
    }

    private function buildCustomAttributeJoin(): string
    {
        $filter = new Term('color_filter', 'red', 'color');

        $aliasResolver = $this->createMock(AliasResolver::class);
        $aliasResolver->method('getAlias')->willReturn('color_filter');

        $subject = new CustomAttributeFilter(
            $this->createResource(),
            $this->createConditionManager(),
            $this->createEavConfig(93),
            $this->createStoreManager(),
            $aliasResolver
        );

        return $this->derivedTable($subject->apply($this->createBaseSelect(), $filter), 'color_filter');
    }

    private function buildVisibilityJoin(): string
    {
        $filter = new Term('visibility_filter', [4], VisibilityFilter::VISIBILITY_FILTER_FIELD);

        $subject = new VisibilityFilter(
            $this->createResource(),
            $this->createConditionManager(),
            $this->createStoreManager(),
            $this->createEavConfig(99)
        );

        $select = $subject->apply($this->createBaseSelect(), $filter, VisibilityFilter::FILTER_BY_JOIN);

        return $this->derivedTable($select, 'visibility_filter');
    }

    public static function derivedTableProvider(): array
    {
        return [
            'custom attribute filter' => ['buildCustomAttributeJoin', 93],
            'visibility filter' => ['buildVisibilityJoin', 99],
        ];
    }

    /**
     * @dataProvider derivedTableProvider
     */
    public function testDerivedTableHasNoNonDeterministicGrouping(string $builder, int $attributeId): void
    {
        $this->assertStringNotContainsStringIgnoringCase(
            'GROUP BY',
            $this->$builder(),
            'Grouping that leaves source_id out is rejected under ONLY_FULL_GROUP_BY '
            . 'and collapses the rows the stock status join needs.'
        );
    }

    /**
     * @dataProvider derivedTableProvider
     */
    public function testDerivedTableKeepsSourceId(string $builder, int $attributeId): void
    {
        $this->assertStringContainsString('`source_id`', $this->$builder());
    }

    /**
     * @dataProvider derivedTableProvider
     */
    public function testDerivedTableStillPreFiltersTheEavIndex(string $builder, int $attributeId): void
    {
        $sql = $this->$builder();

        $this->assertStringContainsString('catalog_product_index_eav', $sql);
        $this->assertStringContainsString('`attribute_id`=' . $attributeId, $sql);
        $this->assertStringContainsString('`store_id`=1', $sql);
    }
}
