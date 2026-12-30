<?php

/**
 * The facet handler builds on the facet query interface, not on the whole search handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetQueryInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TermsFacetTable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * MagicFacetHandler takes any MagicFacetQueryInterface, and MagicSearchHandler is one.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TermsFacetTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class)]
class MagicFacetQueryInterfaceTest extends TestCase {

	/**
	 * The search handler is the facet handler's query source.
	 *
	 * @return void
	 */
	public function testTheSearchHandlerIsAFacetQuerySource(): void {
		$this->assertTrue(
			condition: (new ReflectionClass(objectOrClass: MagicSearchHandler::class))->implementsInterface(interface: MagicFacetQueryInterface::class)
		);
	}//end testTheSearchHandlerIsAFacetQuerySource()

	/**
	 * A reference facet asks the query source for its grouped query, with the table's register.
	 *
	 * @return void
	 */
	public function testAReferenceFacetAsksTheQuerySource(): void {
		$schema   = new Schema();
		$register = new Register();
		$register->setId(3);

		$source = $this->createMock(originalClassName: MagicFacetQueryInterface::class);
		$source->expects($this->once())
			->method('referenceFacetQuery')
			->willReturnCallback(
				function (array $query, MagicReadTable $table, string $property, string $field) use ($schema): mixed {
					$this->assertSame(expected: ['status' => 'open'], actual: $query);
					$this->assertSame(expected: $schema, actual: $table->schema);
					$this->assertSame(expected: 3, actual: $table->registerId);
					$this->assertSame(expected: 'openregister_table_3_7', actual: $table->tableName);
					$this->assertSame(expected: 'owner', actual: $property);
					$this->assertSame(expected: 'name', actual: $field);
					return null;
				}
			);

		$result = (new ReflectionMethod(objectOrMethod: MagicFacetHandler::class, method: 'referenceFacetQuery'))->invoke(
			$this->handler(source: $source),
			new TermsFacetTable(tableName: 'openregister_table_3_7', baseQuery: ['status' => 'open'], register: $register, schema: $schema),
			['property' => 'owner', 'field' => 'name', 'config' => []]
		);

		$this->assertNull(actual: $result);
	}//end testAReferenceFacetAsksTheQuerySource()

	/**
	 * A union facet with a related-row filter is refused by the query source, before any facet query runs.
	 *
	 * @return void
	 */
	public function testAUnionFacetIsRefusedByTheQuerySource(): void {
		$source = $this->createMock(originalClassName: MagicFacetQueryInterface::class);
		$source->expects($this->once())
			->method('refuseRelatedRowFilters')
			->with(['_related' => 'abc'])
			->willThrowException(new RelatedRowFilterNotSupportedException(message: 'refused'));
		$source->expects($this->never())->method('buildFilteredQuery');

		$this->expectException(exception: RelatedRowFilterNotSupportedException::class);

		(new ReflectionMethod(objectOrMethod: MagicFacetHandler::class, method: 'unionFacetConfig'))->invoke(
			$this->handler(source: $source),
			[],
			['_related' => 'abc']
		);
	}//end testAUnionFacetIsRefusedByTheQuerySource()

	/**
	 * A facet handler on the given query source, with mocked connection and logger.
	 *
	 * @param MagicFacetQueryInterface $source The query source.
	 *
	 * @return MagicFacetHandler The handler.
	 */
	private function handler(MagicFacetQueryInterface $source): MagicFacetHandler {
		return new MagicFacetHandler(
			db: $this->createMock(originalClassName: IDBConnection::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			searchHandler: $source
		);
	}//end handler()
}//end class
