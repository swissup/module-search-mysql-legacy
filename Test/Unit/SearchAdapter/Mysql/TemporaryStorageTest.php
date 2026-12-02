<?php
declare(strict_types=1);

namespace Swissup\SearchMysqlLegacy\Test\Unit\SearchAdapter\Mysql;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql as PdoMysql;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use PHPUnit\Framework\TestCase;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\TemporaryStorage;

class TemporaryStorageTest extends TestCase
{
    /**
     * @var PdoMysql
     */
    private $connection;

    /**
     * @var Select|null
     */
    private $storedSelect;

    private function createStorage(?int $maxResultWindow = null): TemporaryStorage
    {
        $this->storedSelect = null;

        $table = $this->createMock(Table::class);
        $table->method('setName')->willReturnSelf();
        $table->method('addColumn')->willReturnSelf();
        $table->method('setOption')->willReturnSelf();
        $table->method('getName')->willReturn('search_tmp_test');

        $this->connection = $this->createMock(PdoMysql::class);
        $this->connection->method('newTable')->willReturn($table);
        $this->connection->method('insertFromSelect')->willReturnCallback(
            function (Select $select): string {
                $this->storedSelect = $select;
                return 'INSERT';
            }
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $args = [$resource, $this->createMock(DeploymentConfig::class)];
        if ($maxResultWindow !== null) {
            $args[] = $maxResultWindow;
        }

        return new TemporaryStorage(...$args);
    }

    private function createSelect(): Select
    {
        return new Select($this->createMock(PdoMysql::class), $this->createMock(SelectRenderer::class));
    }

    public function testPageLimitIsReplacedByTheResultWindow(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();
        $select->limit(12, 24);

        $storage->storeDocumentsFromSelectWithinResultWindow($select);

        $this->assertSame(
            TemporaryStorage::DEFAULT_MAX_RESULT_WINDOW,
            $this->storedSelect->getPart(Select::LIMIT_COUNT),
            'The number of rows materialised into the temporary table must be bounded.'
        );
    }

    public function testOffsetIsDroppedSoPaginationStillWorks(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();
        $select->limit(12, 24);

        $storage->storeDocumentsFromSelectWithinResultWindow($select);

        $this->assertEmpty(
            $this->storedSelect->getPart(Select::LIMIT_OFFSET),
            'The offset belongs to the outer collection, not to the temporary table.'
        );
    }

    public function testSelectWithoutLimitIsBoundedToo(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();

        $storage->storeDocumentsFromSelectWithinResultWindow($select);

        $this->assertSame(
            TemporaryStorage::DEFAULT_MAX_RESULT_WINDOW,
            $this->storedSelect->getPart(Select::LIMIT_COUNT)
        );
    }

    public function testResultWindowIsConfigurable(): void
    {
        $storage = $this->createStorage(50);
        $select = $this->createSelect();
        $select->limit(12, 24);

        $storage->storeDocumentsFromSelectWithinResultWindow($select);

        $this->assertSame(50, $this->storedSelect->getPart(Select::LIMIT_COUNT));
    }

    public function testCallerSelectIsNotModified(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();
        $select->limit(12, 24);

        $storage->storeDocumentsFromSelectWithinResultWindow($select);

        $this->assertSame(12, $select->getPart(Select::LIMIT_COUNT));
        $this->assertSame(24, $select->getPart(Select::LIMIT_OFFSET));
    }

    public function testUnorderedCallSiteIsLeftUnbounded(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();

        $storage->storeDocumentsFromSelect($select);

        $this->assertEmpty(
            $this->storedSelect->getPart(Select::LIMIT_COUNT),
            'Mapper::addMatchQueries stores selects that carry no ORDER BY. A LIMIT on those lets '
            . 'MySQL return an arbitrary subset, so the following match query joins against an '
            . 'incomplete set of candidates.'
        );
    }

    public function testUnorderedCallSiteStillDropsThePageLimit(): void
    {
        $storage = $this->createStorage();
        $select = $this->createSelect();
        $select->limit(12, 24);

        $storage->storeDocumentsFromSelect($select);

        $this->assertEmpty($this->storedSelect->getPart(Select::LIMIT_COUNT));
        $this->assertEmpty($this->storedSelect->getPart(Select::LIMIT_OFFSET));
    }

    public static function nonPositiveWindowProvider(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
        ];
    }

    /**
     * @dataProvider nonPositiveWindowProvider
     */
    public function testNonPositiveResultWindowIsRejected(int $maxResultWindow): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createStorage($maxResultWindow);
    }

    public function testNeitherStoreMethodTakesAnOmittableArgument(): void
    {
        $methods = ['storeDocumentsFromSelect', 'storeDocumentsFromSelectWithinResultWindow'];

        foreach ($methods as $method) {
            $this->assertSame(
                1,
                (new \ReflectionMethod(TemporaryStorage::class, $method))->getNumberOfParameters(),
                sprintf(
                    'An around plugin forwards the arguments it was written against: $proceed($select). '
                    . 'A second argument on %s() would fall back to its default on that call and '
                    . 'silently change what the caller asked for.',
                    $method
                )
            );
        }
    }
}
