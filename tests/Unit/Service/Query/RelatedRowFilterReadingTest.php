<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\QueriedSchema;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowFilterReading;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowNames;
use OCA\OpenRegister\Db\MagicMapper\RelatedRowRbacInterface;
use OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The `_ref` filters read out of a query against the queried schema.
 *
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowFilterReading
 * @uses \OCA\OpenRegister\Service\Query\QueriedSchema
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowNames
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowAccess
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing
 */
final class RelatedRowFilterReadingTest extends TestCase {

	private RelatedRowFilterReading $reading;

	/**
	 * Build the reader over an empty schema lookup.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$names = new RelatedRowNames(
			lookups: new RelatedRowLookups(
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				tableHandler: $this->createMock(MagicTableHandlerInterface::class)
			),
			logger: new NullLogger()
		);
		$this->reading = new RelatedRowFilterReading(
			names: $names,
			following: new RelatedRowReferenceFollowing(
				names: $names,
				access: new RelatedRowAccess(rbac: $this->createMock(RelatedRowRbacInterface::class), logger: new NullLogger())
			)
		);
	}//end setUp()

	/**
	 * A query without a `_ref` block yields no reference filters.
	 *
	 * @return void
	 */
	public function testAQueryWithoutARefBlockYieldsNoFilters(): void {
		$this->assertSame([], $this->reading->referenceFiltersIn(query: ['name' => 'Ada'], queried: new QueriedSchema(schema: null)));
	}//end testAQueryWithoutARefBlockYieldsNoFilters()

	/**
	 * A `_ref` block without the queried schema is refused rather than dropped.
	 *
	 * @return void
	 */
	public function testARefBlockWithoutASchemaIsRefused(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('narrow the query to one schema');
		$this->reading->referenceFiltersIn(query: ['_ref' => ['owner' => ['name' => 'Ada']]], queried: new QueriedSchema(schema: null));
	}//end testARefBlockWithoutASchemaIsRefused()
}//end class
