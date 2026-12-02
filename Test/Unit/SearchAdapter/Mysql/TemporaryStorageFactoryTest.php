<?php
declare(strict_types=1);

namespace Swissup\SearchMysqlLegacy\Test\Unit\SearchAdapter\Mysql;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\TemporaryStorage;
use Swissup\SearchMysqlLegacy\SearchAdapter\Mysql\TemporaryStorageFactory;

class TemporaryStorageFactoryTest extends TestCase
{
    public function testAStorageWithoutTheResultWindowIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/storeDocumentsFromSelectWithinResultWindow/');

        new TemporaryStorageFactory(
            $this->createMock(ObjectManagerInterface::class),
            \Magento\Framework\Search\Adapter\Mysql\TemporaryStorage::class
        );
    }

    public function testTheDefaultInstanceNameIsWhatGetsCreated(): void
    {
        $storage = $this->createMock(TemporaryStorage::class);

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())
            ->method('create')
            ->with(TemporaryStorage::class, [])
            ->willReturn($storage);

        $factory = new TemporaryStorageFactory($objectManager);

        $this->assertSame($storage, $factory->create());
    }

    public function testASubclassIsStillAccepted(): void
    {
        $storage = $this->createMock(TemporaryStorage::class);
        $subclass = get_class($storage);

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->once())
            ->method('create')
            ->with($subclass, [])
            ->willReturn($storage);

        $factory = new TemporaryStorageFactory($objectManager, $subclass);

        $this->assertSame($storage, $factory->create());
    }
}
