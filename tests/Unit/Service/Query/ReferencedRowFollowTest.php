<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\ReferencedRowFollow;
use OCA\OpenRegister\Service\Query\ReferencedRowJoiner;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowClauseWriter;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowFilterTarget;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryFilters;
use OCA\OpenRegister\Service\Query\RelatedRowQueryParts;
use OCA\OpenRegister\Service\Query\RelatedRowSql;
use OCA\OpenRegister\Service\Query\RelatedRowTargets;
use OCA\OpenRegister\Service\Query\PropertyReadRefusal;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * Following a reference for a facet or a sort, and the parts that do it.
 *
 * @covers \OCA\OpenRegister\Service\Query\ReferencedRowFollow
 * @covers \OCA\OpenRegister\Service\Query\ReferencedRowJoiner
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowQueryParts
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowTargets
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowQueryFilters
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowClauseWriter
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowSql
 * @uses \OCA\OpenRegister\Service\Query\ReferencedRowJoinSql
 * @uses \OCA\OpenRegister\Service\Query\PropertyReadRefusal
 * @uses \OCA\OpenRegister\Service\Query\ReferenceFilterParser
 * @uses \OCA\OpenRegister\Service\Query\ReferencedField
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilter
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 * @uses \OCA\OpenRegister\Db\Schema
 */
final class ReferencedRowFollowTest extends TestCase {

	private RelatedRowAccess&MockObject $access;

	private RelatedRowQueryParts $parts;

	/**
	 * Build the parts over a schema lookup that knows `person` and a mocked access check.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlug')->willReturnCallback(fn (string $slug): array => ($slug === 'person' ? [self::person()] : []));
		$this->access = $this->createMock(RelatedRowAccess::class);
		$this->parts  = new RelatedRowQueryParts(
			lookups: new RelatedRowLookups(schemaMapper: $schemas, tableHandler: $this->createMock(MagicTableHandlerInterface::class)),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: $this->access
		);
	}//end setUp()

	/**
	 * The referenced schema.
	 *
	 * @return Schema
	 */
	private static function person(): Schema {
		$person = new Schema();
		$person->setId(12);
		$person->setSlug('person');
		$person->setProperties(['naam' => ['type' => 'string']]);
		return $person;
	}//end person()

	/**
	 * The queried schema, referencing one person and a list of persons.
	 *
	 * @return Schema
	 */
	private static function request(): Schema {
		$request = new Schema();
		$request->setId(7);
		$request->setProperties([
			'aanvrager'   => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/person'],
			'betrokkenen' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uuid', '$ref' => '#/components/schemas/person']],
		]);
		return $request;
	}//end request()

	/**
	 * Every part is built once, and the joiner and writer share one SQL builder.
	 *
	 * @return void
	 */
	public function testThePartsAreWiredOnce(): void {
		$this->assertInstanceOf(RelatedRowQueryFilters::class, $this->parts->filters);
		$this->assertInstanceOf(RelatedRowSql::class, $this->parts->sql);
		$this->assertInstanceOf(RelatedRowClauseWriter::class, $this->parts->writer);
		$this->assertInstanceOf(ReferencedRowJoiner::class, $this->parts->joiner);
		$this->assertInstanceOf(PropertyReadRefusal::class, $this->parts->refusal);
	}//end testThePartsAreWiredOnce()

	/**
	 * A facet follows a readable reference to its schema and a forward filter on the field.
	 *
	 * @return void
	 */
	public function testAFacetFollowsAReadableReference(): void {
		$this->access->method('mayReadProperty')->willReturn(true);
		$follow = $this->follow();

		$followed = $follow->forFacet(reference: new ReferencedField(schema: self::request(), property: 'aanvrager', field: 'naam'));

		$this->assertNotNull($followed);
		$this->assertSame(12, $followed[0]->getId());
		$this->assertSame(RelatedRowFilter::DIRECTION_FORWARD, $followed[1]->direction);
		$this->assertSame('aanvrager', $followed[1]->foreignKey);
		$this->assertSame('naam', $followed[1]->conditions[0]['field']);
	}//end testAFacetFollowsAReadableReference()

	/**
	 * A reference property the caller may not read is not followed, and the joiner joins nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableReferenceIsNotFollowed(): void {
		$this->access->method('mayReadProperty')->willReturn(false);
		$reference = new ReferencedField(schema: self::request(), property: 'aanvrager', field: 'naam');
		$qb        = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->never())->method('innerJoin');

		$this->assertNull($this->follow()->forFacet(reference: $reference));
		$this->assertNull(
			$this->parts->joiner->joinReferenceForFacet(
				target: new RelatedRowFilterTarget(qb: $qb, register: new Register(), organisationScopeFor: static fn (): array => []),
				reference: $reference
			)
		);
	}//end testAnUnreadableReferenceIsNotFollowed()

	/**
	 * A sort through a list of references, or on a reference the caller may not follow, is refused.
	 *
	 * @return void
	 */
	public function testASortRefusesAListOrAnUnreadableReference(): void {
		$this->access->method('mayReadProperty')->willReturn(false);

		try {
			$this->follow()->followedForOrder(
				reference: new ReferencedField(schema: self::request(), property: 'betrokkenen', field: 'naam'),
				key: '_order[betrokkenen.naam]'
			);
			$this->fail('A sort through a list was followed.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertStringContainsString('holds a list of references', $e->getMessage());
		}

		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('_order[aanvrager.naam] cannot be ordered on.');
		$this->follow()->followedForOrder(
			reference: new ReferencedField(schema: self::request(), property: 'aanvrager', field: 'naam'),
			key: '_order[aanvrager.naam]'
		);
	}//end testASortRefusesAListOrAnUnreadableReference()

	/**
	 * An order whose register cannot be read is refused naming the order key.
	 *
	 * @return void
	 */
	public function testAnOrderRegisterFailureNamesTheKey(): void {
		$register = new Register();
		$this->assertSame($register, $this->follow()->refusedForOrder(key: '_order[a.b]', read: static fn (): Register => $register));

		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('_order[a.b] cannot be ordered on: no register');
		$this->follow()->refusedForOrder(key: '_order[a.b]', read: static function (): Register {
			throw new InvalidArgumentException('no register');
		});
	}//end testAnOrderRegisterFailureNamesTheKey()

	/**
	 * A field the caller may not read is not faceted on; a readable one is.
	 *
	 * @return void
	 */
	public function testFacetingFollowsTheReadCheck(): void {
		$schema = new Schema();
		$filter = new RelatedRowFilter(schema: 'cases', foreignKey: 'case', conditions: []);
		$this->access->expects($this->exactly(2))->method('assertReadable')
			->with($filter, $schema)
			->willReturnOnConsecutiveCalls($this->throwException(new ExplicitRevealQueryException('on request only')), null);
		$mayFacetOn = new ReflectionMethod(ReferencedRowFollow::class, 'mayFacetOn');

		$this->assertFalse($mayFacetOn->invoke($this->follow(), $filter, $schema));
		$this->assertTrue($mayFacetOn->invoke($this->follow(), $filter, $schema));
	}//end testFacetingFollowsTheReadCheck()

	/**
	 * A follow over the same lookups and access check as the parts.
	 *
	 * @return ReferencedRowFollow
	 */
	private function follow(): ReferencedRowFollow {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlug')->willReturnCallback(fn (string $slug): array => ($slug === 'person' ? [self::person()] : []));
		$targets = new RelatedRowTargets(
			lookups: new RelatedRowLookups(schemaMapper: $schemas, tableHandler: $this->createMock(MagicTableHandlerInterface::class)),
			logger: new NullLogger()
		);

		return new ReferencedRowFollow(access: $this->access, targets: $targets, filters: new RelatedRowQueryFilters(targets: $targets));
	}//end follow()
}//end class
