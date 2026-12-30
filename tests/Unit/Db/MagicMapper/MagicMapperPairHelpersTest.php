<?php

/**
 * The small pair, text-column, catalogue-name and deleted-marker helpers MagicMapper's union and scan code was split into.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper;
use OCP\DB\IResult;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Direct calls of the private helpers that keep MagicMapper's units under the complexity bound.
 */
class MagicMapperPairHelpersTest extends TestCase {

	/**
	 * Call a private method of a mapper built without its constructor.
	 *
	 * @param string $method The method name.
	 * @param array  $args   The arguments, in order.
	 *
	 * @return mixed The result.
	 */
	private function call(string $method, array $args): mixed {
		$mapper = (new \ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(MagicMapper::class, $method))->invokeArgs($mapper, $args);
	}//end call()

	/**
	 * A pair yields its register and schema only when neither is null.
	 *
	 * @return void
	 */
	public function testPairPartsNeedsBothParts(): void {
		$this->assertSame(expected: [1, 2], actual: $this->call(method: 'pairParts', args: [['register' => 1, 'schema' => 2, 'extra' => 3]]));
		$this->assertNull(actual: $this->call(method: 'pairParts', args: [['register' => 1]]));
		$this->assertNull(actual: $this->call(method: 'pairParts', args: [['register' => null, 'schema' => 2]]));
		$this->assertNull(actual: $this->call(method: 'pairParts', args: [[]]));
	}//end testPairPartsNeedsBothParts()

	/**
	 * A union text column is a string property that is neither a date format nor translatable.
	 *
	 * @return void
	 */
	public function testUnionTextPropertyExcludesDatesAndTranslatableText(): void {
		$this->assertTrue(condition: $this->call(method: 'isUnionTextProperty', args: [[]]));
		$this->assertTrue(condition: $this->call(method: 'isUnionTextProperty', args: [['type' => 'string', 'format' => 'email']]));
		$this->assertFalse(condition: $this->call(method: 'isUnionTextProperty', args: [['type' => 'integer']]));
		$this->assertFalse(condition: $this->call(method: 'isUnionTextProperty', args: [['type' => 'string', 'format' => 'date']]));
		$this->assertFalse(condition: $this->call(method: 'isUnionTextProperty', args: [['format' => 'date-time']]));
		$this->assertFalse(condition: $this->call(method: 'isUnionTextProperty', args: [['type' => 'string', 'translatable' => true]]));
	}//end testUnionTextPropertyExcludesDatesAndTranslatableText()

	/**
	 * A catalogue row's table name is read under either column case, else null.
	 *
	 * @return void
	 */
	public function testCatalogueTableNameReadsEitherColumnCase(): void {
		$this->assertSame(expected: 'oc_a', actual: $this->call(method: 'catalogueTableName', args: [['table_name' => 'oc_a', 'TABLE_NAME' => 'oc_b']]));
		$this->assertSame(expected: 'oc_b', actual: $this->call(method: 'catalogueTableName', args: [['TABLE_NAME' => 'oc_b']]));
		$this->assertNull(actual: $this->call(method: 'catalogueTableName', args: [[]]));
	}//end testCatalogueTableNameReadsEitherColumnCase()

	/**
	 * Only the rows whose deleted marker the filter admits are counted.
	 *
	 * @return void
	 */
	public function testCountAdmittedMarkersCountsTheAdmittedRows(): void {
		$rows   = [
			['_deleted' => '2026-12-20T10:00:00+00:00'],
			['_deleted' => '2026-12-01T10:00:00+00:00'],
			['_deleted' => '2026-12-27T10:00:00+00:00'],
			['_deleted' => null],
		];
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturnCallback(static function () use (&$rows) {
			return array_shift($rows) ?? false;
		});
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-12-15T00:00:00+00:00'));

		$this->assertSame(expected: 2, actual: $this->call(method: 'countAdmittedMarkers', args: [$result, $filter]));
	}//end testCountAdmittedMarkersCountsTheAdmittedRows()
}//end class
