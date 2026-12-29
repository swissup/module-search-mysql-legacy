---
name: codebase-map
description: Navigation map of swissup/module-search-mysql-legacy (Magento 2 module, namespace Swissup\SearchMysqlLegacy) — the MySQL search engine "lmysql", its fulltext index tables, query building, filters, aggregations and paging, and which classes are ported Magento core code and which are the module's own. Use at the start of any task in this repo, before grepping, to find where a query, filter, facet, index, setting or test lives.
---

# Search MySQL Legacy — codebase map

Brings the MySQL fulltext search of Magento 2.3 back to Magento 2.4 as search engine `lmysql`, for
stores without Elasticsearch or OpenSearch. Most classes are core code copied with a new namespace;
`etc/di.xml` plugs them into the engine switches of current core.

## Commands

From the Magento root, inside the php container:

```
vendor/bin/phpunit -c vendor/swissup/module-search-mysql-legacy/phpunit.xml.dist
```

Unit tests only. The bootstrap is in lower-case `tests/`, the tests are in `Test/Unit/`. It climbs up
to the Magento root and autoloads the checkout it lies in, so a worktree must be under that root.

After changes in what is indexed: `bin/magento indexer:reindex catalogsearch_fulltext`.

## Where things are

```
etc/di.xml                       all wiring: engine lists, factories, virtual types, result window
etc/search_engine.xml            what the engine supports
SearchAdapter/Mysql/             request -> SQL -> response (ported)
  Adapter.php                      entry: query()
  Mapper.php                       request -> Select; QueryContainer collects the match queries
  Query/Builder/MatchBuilder.php   text -> MATCH AGAINST, AND/OR mode, limits
  TemporaryStorage.php             ids and scores in a temporary table, result window
  Aggregation/                     facets: Builder, Builder/{Term,Range,Dynamic}
Model/Search/IndexBuilder.php    base select with filters (ported)
Model/Search/FilterMapper/         stock, visibility, attribute, price and category filters as joins
Model/Search/BaseSelectStrategy/   which table the select starts from (the two strategies are in
                                   Model/Adapter/Mysql/BaseSelectStrategy/)
Model/Adapter/Mysql/             (ported)
  Filter/Preprocessor.php          a filter -> SQL condition
  Aggregation/DataProvider.php     facet values; category_ids comes from Plugin/Aggregation/Category
  Dynamic/DataProvider.php         price ranges
Model/Indexer/                   IndexerHandler, IndexStructure, Scope/IndexSwitcher (ported)
Model/ResourceModel/Engine.php   which attribute text goes to the index (ported)
Model/Client/, Setup/Validator   stand-ins for the client and the connection check (own)
Plugin/CatalogSearch/            paging of the collection, facets on attribute pages (own)
```

## Entry points

| What | Where |
|---|---|
| Engine code | `lmysql`, registered in many core classes at once in `etc/di.xml` |
| Settings | `catalog/search/lmysql_query_mode` (`or` / `and`) in `etc/adminhtml/system.xml` |
| Indexer | core `catalogsearch_fulltext`; the module supplies only handler, structure and switcher |
| Tables | `catalogsearch_fulltext_scope{store id}`, built by `Model/Indexer/IndexStructure.php` |
| First tables | patch `Setup/Patch/Data/MySQLCatalogSearchTableCreation.php`, only if `lmysql` is already the engine |
| Event sent | `catalogsearch_query_add_filter_after`, from `Model/Adapter/Mysql/Aggregation/DataProvider.php` |

No routes, cron, console commands or `db_schema.xml`: index tables are created at runtime.

## Query flow

```
core collection -> SearchAdapter\Mysql\Adapter::query()
  Mapper::buildQuery()
    IndexBuilder::build()          select from the index or eav table + filter joins
    MatchBuilder::build()          MATCH AGAINST conditions and score
    Filter\Builder -> Preprocessor SQL conditions of the remaining filters
  TemporaryStorage                 best ids up to the result window -> temporary table
  Aggregation\Builder              facets joined to that table
  Response with documents, facets and total
```

- The select starts from the fulltext table only if there is search text and no visibility or custom
  attribute filter. Otherwise it starts from `catalog_product_index_eav` and joins the fulltext table
  when there is text. `Model/Search/BaseSelectStrategy/StrategyMapper.php` decides.
- The adapter returns all ids of the window and ignores the page. The page is cut in SQL by
  `Plugin/CatalogSearch/Model/ResourceModel/Fulltext/Collection.php`.
- Window size is `maxResultWindow` in `etc/di.xml`. The total is capped by it too.
- `Mapper::addMatchQueries()` stores its intermediate result without the window on purpose: later
  filters still have to see every match.

## Index flow

Core indexer -> `IndexerHandler::saveIndex()`: one row per product and attribute with text prepared by
`Engine`. A full reindex writes to a table with suffix `_tmp` (`Scope/TemporaryResolver`), then
`Scope/IndexSwitcher` drops the live table and renames the new one.

## Ported or own

- **Own**: `Plugin/`, `Setup/`, `Model/Client/`, `Model/Config/`, `Model/Advanced/`, `Test/`, `etc/`.
- **Ported**: the rest. Compare with Magento 2.3 before calling something a bug of this module.
- **Ported, changed here** — keep the change when you sync with core: `Adapter`,
  `TemporaryStorage`, `TemporaryStorageFactory` (result window); `MatchBuilder` (core `Match`, a
  reserved word in PHP 8; query mode and limits); `FilterMapper/CustomAttributeFilter`,
  `FilterMapper/VisibilityFilter` (derived tables); `Dynamic/DataProvider`,
  `Aggregation/Builder/Dynamic` (price ranges).
- The copyright header is no proof: `Model/Client/` and `Setup/Validator.php` are own files with the
  Magento header.
- **Copied but never run**, the core class is used instead: `Model/Fulltext.php`,
  `Model/Indexer/Fulltext/`, `Model/Indexer/ProductFieldset.php`, `Model/Search/Catalog.php`,
  `Model/Search/ItemCollectionProvider.php`, `Model/Search/ReaderPlugin.php`,
  `Model/Search/RequestGenerator/`, `SearchAdapter/Mysql/Field/Resolver.php`,
  `SearchAdapter/Mysql/Filter/Preprocessor.php`,
  `Model/Adapter/Mysql/Aggregation/DataProvider/QueryBuilder.php`. An edit there has no effect.
  From `Model/Search/RequestGenerator.php` only a constant is used.

## Change how a filter works

1. Find its kind in `Model/Search/SelectContainer/SelectContainerBuilder.php`: visibility, custom
   attribute (select, multiselect, yes/no) or other.
2. The join is in `Model/Search/FilterMapper/`: `CustomAttributeFilter` for attributes,
   `ExclusionStrategy` for price and category, `StaticAttributeStrategy` for static ones.
3. The condition of price, category and the other non-join filters is in
   `Model/Adapter/Mysql/Filter/Preprocessor.php`. Its aliases must match those of the join
   (`Model/Adapter/Mysql/Filter/AliasResolver.php`).

## Gotchas

- `etc/di.xml` makes `lmysql` the default engine of `EngineResolver`: if the saved engine is not
  installed any more, the store runs on MySQL and only the log says so. Ask `EngineResolver` for the engine, as
  the paging plugin does, not the config value.
- The preference for `Magento\Framework\Search\Dynamic\DataProviderInterface` is global, not per
  engine. Core Elasticsearch sets the same one; the module loaded last wins.
- Do not `GROUP BY` in the derived eav tables: rows of one product differ in `source_id`, and the
  stock join of its children needs them all.
- `TemporaryStorageFactory` throws if DI gives it a class that does not extend the module's
  `TemporaryStorage`: another storage would ignore the window.
- The alias `search_index` is also used for the eav table when there is no search text.
- `Setup/Validator.php` never fails: `LMysql::ping()` always answers true.
- `FilterContext` receives `TermDropdownStrategy` and never calls it; attribute filters go through
  `CustomAttributeFilter`.

`README.md` covers installation, the database version check and the query mode.

## Keeping this map current

Update it in the PR that changes a ported file, wires a new core class in `etc/di.xml`, or adds a
top-level directory. Stable facts only: no versions or counts. If the code disagrees, fix the map.
