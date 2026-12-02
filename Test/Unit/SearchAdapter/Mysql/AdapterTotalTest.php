<?php
declare(strict_types=1);

namespace Swissup\SearchMysqlLegacy\Test\Unit\SearchAdapter\Mysql;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql as PdoMysql;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;
use Magento\Framework\DB\Select\SelectRenderer;
use Magento\Framework\Search\RequestInterface;
use PHPUnit\Framework\TestCase;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\Adapter;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\Aggregation\Builder as AggregationBuilder;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\Mapper;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\ResponseFactory;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\TemporaryStorage;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\TemporaryStorageFactory;

/**
 * The temporary table holds at most one result window, so the total the response reports must not
 * promise pages the table cannot serve.
 */
class AdapterTotalTest extends TestCase
{
    /**
     * @var array|null
     */
    private $response;

    private function createAdapter(int $matchingRows, int $maxResultWindow): Adapter
    {
        $this->response = null;

        $connection = $this->createMock(PdoMysql::class);
        $connection->method('select')->willReturnCallback(
            fn () => new Select($this->createMock(PdoMysql::class), $this->createMock(SelectRenderer::class))
        );
        $connection->method('fetchAssoc')->willReturn([]);
        $connection->method('fetchOne')->willReturn((string) $matchingRows);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);

        $mapper = $this->createMock(Mapper::class);
        $mapper->method('buildQuery')->willReturn(
            new Select($this->createMock(PdoMysql::class), $this->createMock(SelectRenderer::class))
        );

        $storage = $this->createMock(TemporaryStorage::class);
        $storage->method('storeDocumentsFromSelectWithinResultWindow')
            ->willReturn($this->createMock(Table::class));
        $storage->expects($this->never())->method('storeDocumentsFromSelect');
        $storage->method('getMaxResultWindow')->willReturn($maxResultWindow);

        $storageFactory = $this->createMock(TemporaryStorageFactory::class);
        $storageFactory->method('create')->willReturn($storage);

        $aggregationBuilder = $this->createMock(AggregationBuilder::class);
        $aggregationBuilder->method('build')->willReturn([]);

        $responseFactory = $this->createMock(ResponseFactory::class);
        $responseFactory->method('create')->willReturnCallback(
            function (array $response) {
                $this->response = $response;
                return $this->createMock(\Magento\Framework\Search\ResponseInterface::class);
            }
        );

        return new Adapter($mapper, $responseFactory, $resource, $aggregationBuilder, $storageFactory);
    }

    public function testTotalIsClampedToTheResultWindow(): void
    {
        $adapter = $this->createAdapter(50000, 10000);

        $adapter->query($this->createMock(RequestInterface::class));

        $this->assertSame(
            10000,
            $this->response['total'],
            'Reporting more rows than the temporary table holds offers pages that read past its end '
            . 'and come back empty.'
        );
    }

    public function testTotalBelowTheWindowIsReportedUnchanged(): void
    {
        $adapter = $this->createAdapter(42, 10000);

        $adapter->query($this->createMock(RequestInterface::class));

        $this->assertSame(42, $this->response['total']);
    }
}
