<?php

/**
 * The small lookup helpers MagicMapper's uuid, locate, catalogue, bulk-group and facet code was split into.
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

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Direct calls of the private helpers that keep MagicMapper's units under the complexity bound.
 */
class MagicMapperLookupHelpersTest extends TestCase {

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
	 * A locate row names its table and id under either column case, and only when both are there.
	 *
	 * @return void
	 */
	public function testIdentifierHitReadsEitherColumnCase(): void {
		$this->assertSame(expected: ['table' => 'oc_t', 'id' => 7], actual: $this->call(method: 'identifierHit', args: [['src_table' => 'oc_t', 'hit_id' => '7']]));
		$this->assertSame(expected: ['table' => 'oc_u', 'id' => 8], actual: $this->call(method: 'identifierHit', args: [['SRC_TABLE' => 'oc_u', 'HIT_ID' => 8]]));
		$this->assertNull(actual: $this->call(method: 'identifierHit', args: [['src_table' => 'oc_t']]));
		$this->assertNull(actual: $this->call(method: 'identifierHit', args: [false]));
	}//end testIdentifierHitReadsEitherColumnCase()

	/**
	 * An object's uuid comes from `@self` first, then from its top level, else it is null.
	 *
	 * @return void
	 */
	public function testUuidInObjectPrefersTheSelfBlock(): void {
		$this->assertSame(expected: 'a', actual: $this->call(method: 'uuidInObject', args: [['@self' => ['id' => 'a', 'uuid' => 'b'], 'id' => 'c']]));
		$this->assertSame(expected: 'b', actual: $this->call(method: 'uuidInObject', args: [['@self' => ['uuid' => 'b'], 'id' => 'c']]));
		$this->assertSame(expected: 'c', actual: $this->call(method: 'uuidInObject', args: [['id' => 'c', 'uuid' => 'd']]));
		$this->assertSame(expected: 'd', actual: $this->call(method: 'uuidInObject', args: [['uuid' => 'd']]));
		$this->assertNull(actual: $this->call(method: 'uuidInObject', args: [[]]));
	}//end testUuidInObjectPrefersTheSelfBlock()

	/**
	 * A register and schema pair is returned only when both are real entities.
	 *
	 * @return void
	 */
	public function testModelsOfNeedsBothARegisterAndASchema(): void {
		$register = new Register();
		$schema   = new Schema();

		$this->assertSame(expected: [$register, $schema], actual: $this->call(method: 'modelsOf', args: [['register' => $register, 'schema' => $schema, 'object' => null]]));
		$this->assertNull(actual: $this->call(method: 'modelsOf', args: [['register' => $register]]));
		$this->assertNull(actual: $this->call(method: 'modelsOf', args: [['register' => $register, 'schema' => 'x']]));
		$this->assertNull(actual: $this->call(method: 'modelsOf', args: [[]]));
	}//end testModelsOfNeedsBothARegisterAndASchema()

	/**
	 * A bulk group without a register or a schema is refused, one with both is not.
	 *
	 * @return void
	 */
	public function testAssertBulkContextRefusesAMissingRegisterOrSchema(): void {
		$group = new MagicBulkSaveGroup(insertObjects: []);
		$this->assertSame(expected: [], actual: $this->call(method: 'firstSelfBlock', args: [$group]));

		$group = new MagicBulkSaveGroup(insertObjects: [['@self' => ['register' => 3]]]);
		$this->assertSame(expected: ['register' => 3], actual: $this->call(method: 'firstSelfBlock', args: [$group]));

		try {
			$this->call(method: 'assertBulkContext', args: [$group]);
			$this->fail(message: 'A group without a register and a schema must be refused.');
		} catch (Exception $e) {
			$this->assertSame(expected: 'Cannot bulk save without register and schema context', actual: $e->getMessage());
		}

		$group->register = new Register();
		$group->schema   = new Schema();
		$this->assertNull(actual: $this->call(method: 'assertBulkContext', args: [$group]));
	}//end testAssertBulkContextRefusesAMissingRegisterOrSchema()

	/**
	 * Facet schema ids come from the list keys, else from the single schema key, else none.
	 *
	 * @return void
	 */
	public function testFacetSchemaIdsFallBackFromListToSingleSchema(): void {
		$this->assertSame(expected: [1, 2], actual: $this->call(method: 'facetSchemaIds', args: [['@self' => ['schemas' => [1, 2], 'schema' => 9]]]));
		$this->assertSame(expected: [3], actual: $this->call(method: 'facetSchemaIds', args: [['_schemas' => [3]]]));
		$this->assertSame(expected: [5], actual: $this->call(method: 'facetSchemaIds', args: [['@self' => ['schema' => 5]]]));
		$this->assertSame(expected: [6], actual: $this->call(method: 'facetSchemaIds', args: [['_schema' => 6]]));
		$this->assertSame(expected: [7], actual: $this->call(method: 'facetSchemaIds', args: [['schema' => 7]]));
		$this->assertSame(expected: [], actual: $this->call(method: 'facetSchemaIds', args: [[]]));
		$this->assertSame(expected: [], actual: $this->call(method: 'facetSchemaIds', args: [['_schemas' => 'x']]));
	}//end testFacetSchemaIdsFallBackFromListToSingleSchema()
}//end class
