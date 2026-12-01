<?php

namespace Swissup\SearchMysqlLegacy\Plugin\CatalogSearch\Model\ResourceModel\Fulltext;

class Collection
{
    private const SUPPORTED_ENGINES = ['mysql', 'lmysql'];

    /**
     * @var \Magento\Framework\Search\EngineResolverInterface
     */
    private $engineResolver;

    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfigInterface @deprecated unused
     * @param \Magento\Framework\Search\EngineResolverInterface|null $engineResolver
     */
    public function __construct(
        \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfigInterface,
        ?\Magento\Framework\Search\EngineResolverInterface $engineResolver = null
    ) {
        $this->engineResolver = $engineResolver ?: \Magento\Framework\App\ObjectManager::getInstance()
            ->get(\Magento\Framework\Search\EngineResolverInterface::class);
    }

    /**
     *
     * @param  \Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection $subject
     * @param  boolean                                                        $printQuery
     * @param  boolean                                                        $logQuery
     * @return []
     */
    public function before_loadEntities(
        \Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection $subject,
        $printQuery = false,
        $logQuery = false

    ) {
        $curPage = $subject->getCurPage();
        $pageSize = $subject->getPageSize();

        // EngineResolver falls back to the module's defaultEngine when catalog/search/engine names
        // an engine that is no longer installed, so the stored value is not what serves the request.
        $currentSearchEngine = $this->engineResolver->getCurrentSearchEngine();

        if ($pageSize && in_array($currentSearchEngine, self::SUPPORTED_ENGINES, true)) {
            $subject->getSelect()->limitPage($curPage, $pageSize);
        }

        return [$printQuery, $logQuery];
    }
}
