<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\QueriedSchema;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryFilters;
use OCA\OpenRegister\Service\Query\RelatedRowTargets;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The related-row and reference filters read out of a query.
 *
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowQueryFilters
 * @uses \OCA\OpenRegister\Service\Query\QueriedSchema
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowTargets
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilter
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilterParser
 * @uses \OCA\OpenRegister\Service\Query\ReferenceRegister
 * @uses \OCA\OpenRegister\Db\Schema
 */
final class RelatedRowQueryFiltersTest extends TestCase {

	private RelatedRowQueryFilters $filters;

	/**
	 * Build the reader over an empty schema lookup.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->filters = new RelatedRowQueryFilters(
			targets: new RelatedRowTargets(
				lookups: new RelatedRowLookups(
					schemaMapper: $this->createMock(SchemaMapperInterface::class),
					tableHandler: $this->createMock(MagicTableHandlerInterface::class)
				),
				logger: new NullLogger()
			)
		);
	}//end setUp()

	/**
	 * A filter on the given foreign key.
	 *
	 * @param string $foreignKey The foreign key.
	 *
	 * @return RelatedRowFilter
	 */
	private static function filter(string $foreignKey = 'case'): RelatedRowFilter {
		return new RelatedRowFilter(schema: 'cases', foreignKey: $foreignKey, conditions: []);
	}//end filter()

	/**
	 * A query without filter blocks yields no filters.
	 *
	 * @return void
	 */
	public function testAQueryWithoutBlocksYieldsNoFilters(): void {
		$this->assertSame([], $this->filters->filtersIn(query: ['name' => 'Ada']));
		$this->assertSame([], $this->filters->referenceFiltersIn(query: ['name' => 'Ada'], queried: new QueriedSchema(schema: null)));
	}//end testAQueryWithoutBlocksYieldsNoFilters()

	/**
	 * A `_related` block becomes an inverse filter on the named schema.
	 *
	 * @return void
	 */
	public function testARelatedBlockBecomesAFilter(): void {
		$filters = $this->filters->filtersIn(
			query: ['_related' => ['notes' => ['case' => ['title' => 'urgent']]]]
		);

		$this->assertCount(1, $filters);
		$this->assertSame('notes', $filters[0]->schema);
		$this->assertSame('case', $filters[0]->foreignKey);
	}//end testARelatedBlockBecomesAFilter()

	/**
	 * A `_ref` block without the queried schema is refused rather than dropped.
	 *
	 * @return void
	 */
	public function testAReferenceBlockWithoutASchemaIsRefused(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('narrow the query to one schema');
		$this->filters->referenceFiltersIn(query: ['_ref' => ['owner' => ['name' => 'Ada']]], queried: new QueriedSchema(schema: null));
	}//end testAReferenceBlockWithoutASchemaIsRefused()

	/**
	 * A property definition that is not an object leaves the filter as parsed.
	 *
	 * @return void
	 */
	public function testANonObjectPropertyDefinitionLeavesTheFilterAlone(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getProperties')->willReturn(['case' => 'string']);
		$filter = self::filter();

		$this->assertSame($filter, $this->filters->shapedForProperty(schema: $schema, filter: $filter));
	}//end testANonObjectPropertyDefinitionLeavesTheFilterAlone()

	/**
	 * A list-typed reference property joins through the list.
	 *
	 * @return void
	 */
	public function testAListPropertyJoinsThroughTheList(): void {
		$schema = new Schema();
		$schema->setProperties(['case' => ['type' => 'array', 'items' => ['type' => 'string']], 'owner' => ['type' => 'string']]);

		$this->assertTrue($this->filters->shapedForProperty(schema: $schema, filter: self::filter())->throughList);
		$this->assertFalse($this->filters->shapedForProperty(schema: $schema, filter: self::filter('owner'))->throughList);
	}//end testAListPropertyJoinsThroughTheList()
}//end class
