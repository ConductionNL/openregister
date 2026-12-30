<?php

/**
 * The small refusal, grouping, relation and search helpers MagicMapper's write and search code was split into.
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

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * Direct calls of the private helpers that keep MagicMapper's units under the complexity bound.
 */
class MagicMapperGuardHelpersTest extends TestCase {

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
	 * A stored row that is missing or carries a deletion marker is not live.
	 *
	 * @return void
	 */
	public function testAStoredRowIsMissingOrDeleted(): void {
		$live    = new ObjectEntity();
		$deleted = new ObjectEntity();
		$deleted->setDeleted(['deletedAt' => '2026-12-01T00:00:00+00:00']);

		$this->assertTrue($this->call('isMissingOrDeleted', [null]));
		$this->assertTrue($this->call('isMissingOrDeleted', [$deleted]));
		$this->assertFalse($this->call('isMissingOrDeleted', [$live]));
	}//end testAStoredRowIsMissingOrDeleted()

	/**
	 * A create's refusal is thrown only when there is a refusal and the stored row is not live.
	 *
	 * @return void
	 */
	public function testRefusalIsThrownOnlyForAMissingOrDeletedRow(): void {
		$refusal = new RuntimeException('refused');

		$this->assertNull($this->call('refuseUnlessStoredRowIsLive', [null, null]));
		$this->assertNull($this->call('refuseUnlessStoredRowIsLive', [$refusal, new ObjectEntity()]));

		$this->expectExceptionObject($refusal);
		$this->call('refuseUnlessStoredRowIsLive', [$refusal, null]);
	}//end testRefusalIsThrownOnlyForAMissingOrDeletedRow()

	/**
	 * A bulk-saved object is grouped by register and schema, the save's register standing in when the object names none.
	 *
	 * @return void
	 */
	public function testBulkGroupKeyUsesTheObjectsRegisterElseTheDefault(): void {
		$default = new Register();
		$default->setId(4);

		$this->assertSame('3_9', $this->call('bulkGroupKey', [['@self' => ['schema' => 9, 'register' => 3]], $default]));
		$this->assertSame('4_9', $this->call('bulkGroupKey', [['@self' => ['schema' => 9]], $default]));
		$this->assertSame('_9', $this->call('bulkGroupKey', [['@self' => ['schema' => 9]], null]));
		$this->assertNull($this->call('bulkGroupKey', [['@self' => ['register' => 3]], $default]));
		$this->assertSame(3, $this->call('bulkGroupRegisterId', [['@self' => ['register' => 3]], $default]));
		$this->assertNull($this->call('bulkGroupRegisterId', [[], null]));
	}//end testBulkGroupKeyUsesTheObjectsRegisterElseTheDefault()

	/**
	 * Bulk inserts are grouped under their key, and an object without a schema is left out.
	 *
	 * @return void
	 */
	public function testGroupBulkInsertsBySchemaGroupsByKey(): void {
		$one   = ['@self' => ['schema' => 9, 'register' => 3], 'n' => 1];
		$two   = ['@self' => ['schema' => 9, 'register' => 3], 'n' => 2];
		$other = ['@self' => ['schema' => 8, 'register' => 3], 'n' => 3];
		$none  = ['@self' => ['register' => 3], 'n' => 4];

		$this->assertSame(
			['3_9' => [$one, $two], '3_8' => [$other]],
			$this->call('groupBulkInsertsBySchema', [[$one, $two, $other, $none], null])
		);
	}//end testGroupBulkInsertsBySchemaGroupsByKey()

	/**
	 * A `uses` uuid narrows the relation filter: alone it stays a string, next to others it becomes a distinct list.
	 *
	 * @return void
	 */
	public function testNarrowedToUsesMergesTheUsesUuid(): void {
		$this->assertSame(['a' => 1], $this->call('narrowedToUses', [['a' => 1], null]));
		$this->assertSame(['a' => 1], $this->call('narrowedToUses', [['a' => 1], '']));
		$this->assertSame(['_relations_contains' => 'u'], $this->call('narrowedToUses', [[], 'u']));
		$this->assertSame(['_relations_contains' => 'u'], $this->call('narrowedToUses', [['_relations_contains' => 'u'], 'u']));
		$this->assertSame(['_relations_contains' => ['x', 'u']], $this->call('narrowedToUses', [['_relations_contains' => 'x'], 'u']));
		$this->assertSame(['x', 'y', 'u'], $this->call('relationsContainingUses', [['x', 'y'], 'u']));
	}//end testNarrowedToUsesMergesTheUsesUuid()

	/**
	 * A request without a usable text term has no unscoped search to run.
	 *
	 * @return void
	 */
	public function testAnUnscopedSearchWithoutATermIsNull(): void {
		$this->assertNull($this->call('searchUnscopedByTerm', [['search' => ['_search' => '  ']]]));
		$this->assertNull($this->call('searchUnscopedByTerm', [['search' => []]]));
		$this->assertNull($this->call('searchUnscoped', [['search' => ['_relations_contains' => null]]]));
	}//end testAnUnscopedSearchWithoutATermIsNull()
}//end class
