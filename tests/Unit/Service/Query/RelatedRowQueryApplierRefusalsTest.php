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
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowNames;
use OCA\OpenRegister\Service\Query\RelatedRowQueryApplier;
use OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ExplicitRevealQueryException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class)]
final class RelatedRowQueryApplierRefusalsTest extends TestCase {

	private RelatedRowAccess&MockObject $access;

	private RelatedRowQueryApplier $applier;

	private RelatedRowReferenceFollowing $following;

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
		$this->following = new RelatedRowReferenceFollowing(
			names: new RelatedRowNames(
				lookups: new RelatedRowLookups(
					schemaMapper: $this->createMock(SchemaMapperInterface::class),
					tableHandler: $this->createMock(MagicTableHandlerInterface::class)
				),
				logger: new NullLogger()
			),
			access: $this->access
		);
	}//end setUp()

	/**
	 * Invoke a method of the applier's filter application, or a private one of the reference following.
	 *
	 * @param string $method The method name
	 * @param array  $args   Named arguments
	 *
	 * @return mixed The return value.
	 */
	private function call(string $method, array $args) {
		if ($method === 'refusedAsCallerMistake') {
			$parts = (new ReflectionProperty(RelatedRowQueryApplier::class, 'parts'))->getValue($this->applier);
			return $parts->filters->refusedAsCallerMistake(...$args);
		}

		return (new ReflectionMethod(RelatedRowReferenceFollowing::class, $method))->invokeArgs($this->following, $args);
	}//end call()

	/**
	 * A filter on the given foreign key.
	 *
	 * @param string $foreignKey The foreign key
	 *
	 * @return RelatedRowFilter The filter.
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
				$this->call('refusedAsCallerMistake', ['read' => static function () use ($refusal): array {
					throw $refusal;
				}]);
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
			$this->call('refusedAsCallerMistake', ['read' => static function () use ($cause): array {
				throw $cause;
			}]);
			$this->fail('The invalid argument escaped unwrapped.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertSame('bad block', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}

		$this->assertSame(['ok'], $this->call('refusedAsCallerMistake', ['read' => static fn (): array => ['ok']]));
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

		$this->assertFalse($this->call('mayFacetOn', ['filter' => $filter, 'schema' => $schema]));
		$this->assertTrue($this->call('mayFacetOn', ['filter' => $filter, 'schema' => $schema]));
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

		$this->assertSame($filter, $this->call('shapedForProperty', ['schema' => $schema, 'filter' => $filter]));
	}//end testANonObjectPropertyDefinitionLeavesTheFilterAlone()
}//end class
