<?php

/**
 * RelatedRowQueryApplier: how refusals pass through, faceting access and property shaping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowFilterReading;
use OCA\OpenRegister\Service\Query\RelatedRowFilterShape;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Query\RelatedRowReferenceFollow;
use OCA\OpenRegister\Service\Query\RelatedRowSchemaResolver;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\OpenRegister\Service\Query\RelatedRowQueryApplier
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowFilter
 * @uses \OCA\OpenRegister\Service\Query\RelatedRowLookups
 */
final class RelatedRowQueryApplierRefusalsTest extends TestCase {

	private RelatedRowAccess&MockObject $access;

	private RelatedRowQueryApplier $applier;

	/**
	 * Build the applier over a mocked access check.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->access = $this->createMock(RelatedRowAccess::class);
		$this->applier = new RelatedRowQueryApplier(
			lookups: new RelatedRowLookups(
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				tableHandler: $this->createMock(MagicTableHandlerInterface::class)
			),
			db: $this->createMock(IDBConnection::class),
			logger: new NullLogger(),
			access: $this->access
		);
	}//end setUp()

	/**
	 * A filter reading over mocked lookups.
	 *
	 * @return RelatedRowFilterReading
	 */
	private function reading(): RelatedRowFilterReading {
		return new RelatedRowFilterReading(
			resolver: new RelatedRowSchemaResolver(
				lookups: new RelatedRowLookups(
					schemaMapper: $this->createMock(SchemaMapperInterface::class),
					tableHandler: $this->createMock(MagicTableHandlerInterface::class)
				),
				logger: new NullLogger()
			)
		);
	}//end reading()

	/**
	 * A filter on the given foreign key.
	 *
	 * @param string $foreignKey The foreign key.
	 *
	 * @return RelatedRowFilter
	 */
	private function filter(string $foreignKey = 'case'): RelatedRowFilter {
		return new RelatedRowFilter(schema: 'cases', foreignKey: $foreignKey, conditions: []);
	}//end filter()

	/**
	 * An unsupported-filter or reveal refusal passes through unchanged.
	 *
	 * @return void
	 */
	public function testARefusalPassesThroughUnchanged(): void {
		foreach ([new RelatedRowFilterNotSupportedException('nope'), new ExplicitRevealQueryException('reveal')] as $refusal) {
			try {
				$this->reading()->callerMistake(read: static function () use ($refusal): array {
					throw $refusal;
				});
				$this->fail('The refusal was swallowed.');
			} catch (InvalidArgumentException $e) {
				$this->assertSame($refusal, $e);
			}
		}
	}//end testARefusalPassesThroughUnchanged()

	/**
	 * Any other invalid argument becomes an unsupported-filter refusal carrying its message.
	 *
	 * @return void
	 */
	public function testAnInvalidArgumentBecomesAnUnsupportedFilterRefusal(): void {
		$cause = new InvalidArgumentException('bad block');
		try {
			$this->reading()->callerMistake(read: static function () use ($cause): array {
				throw $cause;
			});
			$this->fail('The invalid argument escaped unwrapped.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertSame('bad block', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}

		$this->assertSame(['ok'], $this->reading()->callerMistake(read: static fn (): array => ['ok']));
	}//end testAnInvalidArgumentBecomesAnUnsupportedFilterRefusal()

	/**
	 * A field the caller may not read is not faceted on; a readable one is.
	 *
	 * @return void
	 */
	public function testFacetingFollowsTheReadCheck(): void {
		$schema = new Schema();
		$filter = $this->filter();
		$this->access->expects($this->exactly(2))->method('assertReadable')
			->with($filter, $schema)
			->willReturnOnConsecutiveCalls($this->throwException(new ExplicitRevealQueryException('on request only')), null);

		$this->access->method('mayReadProperty')->willReturn(true);
		$follow    = new RelatedRowReferenceFollow(
			resolver: new RelatedRowSchemaResolver(
				lookups: new RelatedRowLookups(
					schemaMapper: $this->createMock(SchemaMapperInterface::class),
					tableHandler: $this->createMock(MagicTableHandlerInterface::class)
				),
				logger: new NullLogger()
			),
			access: $this->access
		);
		$reference = new ReferencedField(schema: new Schema(), property: 'case', field: 'title');

		$this->assertFalse($follow->mayFollow(reference: $reference, filter: $filter, referenced: $schema));
		$this->assertTrue($follow->mayFollow(reference: $reference, filter: $filter, referenced: $schema));
	}//end testFacetingFollowsTheReadCheck()

	/**
	 * A property definition that is not an object leaves the filter as parsed.
	 *
	 * @return void
	 */
	public function testANonObjectPropertyDefinitionLeavesTheFilterAlone(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getProperties')->willReturn(['case' => 'string']);
		$filter = $this->filter();

		$this->assertSame($filter, (new RelatedRowFilterShape())->forProperty(schema: $schema, filter: $filter));
	}//end testANonObjectPropertyDefinitionLeavesTheFilterAlone()
}//end class
