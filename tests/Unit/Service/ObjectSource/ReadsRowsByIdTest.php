<?php

/**
 * ReadsRowsByIdTest: an in-memory object source finds one row by id and pages the rest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\ReadsRowsById;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A source over fixed rows that counts its reads.
 */
final class FixedRowsSource {
	use ReadsRowsById;

	/**
	 * How often the rows were read.
	 *
	 * @var integer
	 */
	public int $reads = 0;

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 */
	public function __construct(private readonly array $rows) {
	}//end __construct()

	/**
	 * The rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function readRows(): array {
		$this->reads++;

		return $this->rows;
	}//end readRows()
}//end class

#[CoversClass(\OCA\OpenRegister\Service\ObjectSource\ReadsRowsById::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ReadsRowsByIdTest extends TestCase {

	/**
	 * A sourced table in register 3, schema 8.
	 *
	 * @return SourcedTable
	 */
	private static function table(): SourcedTable {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(8);

		return new SourcedTable(table: new RegisterSchema(register: $register, schema: $schema));
	}//end table()

	/**
	 * Numbered rows.
	 *
	 * @param int $count How many.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(int $count): array {
		$rows = [];
		for ($i = 1; $i <= $count; $i++) {
			$rows[] = ['id' => $i, 'title' => 'Kaart '.$i];
		}

		return $rows;
	}//end rows()

	/**
	 * A row is found by its id compared as text, and becomes an entity in the table's register and schema.
	 *
	 * @return void
	 */
	public function testFindReturnsTheRowWithThatId(): void {
		$found = (new FixedRowsSource(self::rows(3)))->find(self::table(), '2');

		$this->assertInstanceOf(ObjectEntity::class, $found);
		$this->assertSame('2', $found->getUuid());
		$this->assertSame('3', $found->getRegister());
		$this->assertSame('8', $found->getSchema());
		$this->assertSame(['id' => 2, 'title' => 'Kaart 2'], $found->getObject());
	}//end testFindReturnsTheRowWithThatId()

	/**
	 * An unknown id finds nothing; the first match wins.
	 *
	 * @return void
	 */
	public function testFindMissesUnknownIdsAndTakesTheFirstMatch(): void {
		$source = new FixedRowsSource([['title' => 'zonder id'], ['id' => 'a', 'title' => 'eerste'], ['id' => 'a', 'title' => 'tweede']]);

		$this->assertNull($source->find(self::table(), 'b'));
		$this->assertSame('eerste', $source->find(self::table(), 'a')->getObject()['title']);
	}//end testFindMissesUnknownIdsAndTakesTheFirstMatch()

	/**
	 * Without paging, the first 200 rows are listed, in order.
	 *
	 * @return void
	 */
	public function testFindAllListsTheFirst200ByDefault(): void {
		$source = new FixedRowsSource(self::rows(250));

		$all = $source->findAll(self::table());

		$this->assertCount(200, $all);
		$this->assertSame('1', $all[0]->getUuid());
		$this->assertSame('200', $all[199]->getUuid());
		$this->assertSame(1, $source->reads);
	}//end testFindAllListsTheFirst200ByDefault()

	/**
	 * A limit and offset page through the rows; a page past the end is empty.
	 *
	 * @return void
	 */
	public function testFindAllPagesByLimitAndOffset(): void {
		$source = new FixedRowsSource(self::rows(10));

		$page = $source->findAll(self::table(), ['limit' => '3', 'offset' => '4']);
		$past = $source->findAll(self::table(), ['limit' => 5, 'offset' => 50]);

		$this->assertSame(['5', '6', '7'], array_map(static fn (ObjectEntity $e): string => $e->getUuid(), $page));
		$this->assertSame([], $past);
	}//end testFindAllPagesByLimitAndOffset()

	/**
	 * A listed row without an id becomes an entity with an empty uuid.
	 *
	 * @return void
	 */
	public function testListedRowWithoutIdHasAnEmptyUuid(): void {
		$all = (new FixedRowsSource([['title' => 'los']]))->findAll(self::table());

		$this->assertSame('', $all[0]->getUuid());
		$this->assertSame('los', $all[0]->getObject()['title']);
	}//end testListedRowWithoutIdHasAnEmptyUuid()
}//end class
