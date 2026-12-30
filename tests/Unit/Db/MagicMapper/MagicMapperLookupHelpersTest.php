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
		$this->assertSame(['table' => 'oc_t', 'id' => 7], $this->call('identifierHit', [['src_table' => 'oc_t', 'hit_id' => '7']]));
		$this->assertSame(['table' => 'oc_u', 'id' => 8], $this->call('identifierHit', [['SRC_TABLE' => 'oc_u', 'HIT_ID' => 8]]));
		$this->assertNull($this->call('identifierHit', [['src_table' => 'oc_t']]));
		$this->assertNull($this->call('identifierHit', [false]));
	}//end testIdentifierHitReadsEitherColumnCase()

	/**
	 * An object's uuid comes from `@self` first, then from its top level, else it is null.
	 *
	 * @return void
	 */
	public function testUuidInObjectPrefersTheSelfBlock(): void {
		$this->assertSame('a', $this->call('uuidInObject', [['@self' => ['id' => 'a', 'uuid' => 'b'], 'id' => 'c']]));
		$this->assertSame('b', $this->call('uuidInObject', [['@self' => ['uuid' => 'b'], 'id' => 'c']]));
		$this->assertSame('c', $this->call('uuidInObject', [['id' => 'c', 'uuid' => 'd']]));
		$this->assertSame('d', $this->call('uuidInObject', [['uuid' => 'd']]));
		$this->assertNull($this->call('uuidInObject', [[]]));
	}//end testUuidInObjectPrefersTheSelfBlock()

	/**
	 * A register and schema pair is returned only when both are real entities.
	 *
	 * @return void
	 */
	public function testModelsOfNeedsBothARegisterAndASchema(): void {
		$register = new Register();
		$schema   = new Schema();

		$this->assertSame([$register, $schema], $this->call('modelsOf', [['register' => $register, 'schema' => $schema, 'object' => null]]));
		$this->assertNull($this->call('modelsOf', [['register' => $register]]));
		$this->assertNull($this->call('modelsOf', [['register' => $register, 'schema' => 'x']]));
		$this->assertNull($this->call('modelsOf', [[]]));
	}//end testModelsOfNeedsBothARegisterAndASchema()

	/**
	 * A bulk group without a register or a schema is refused, one with both is not.
	 *
	 * @return void
	 */
	public function testAssertBulkContextRefusesAMissingRegisterOrSchema(): void {
		$group = new MagicBulkSaveGroup(insertObjects: []);
		$this->assertSame([], $this->call('firstSelfBlock', [$group]));

		$group = new MagicBulkSaveGroup(insertObjects: [['@self' => ['register' => 3]]]);
		$this->assertSame(['register' => 3], $this->call('firstSelfBlock', [$group]));

		try {
			$this->call('assertBulkContext', [$group]);
			$this->fail('A group without a register and a schema must be refused.');
		} catch (Exception $e) {
			$this->assertSame('Cannot bulk save without register and schema context', $e->getMessage());
		}

		$group->register = new Register();
		$group->schema   = new Schema();
		$this->assertNull($this->call('assertBulkContext', [$group]));
	}//end testAssertBulkContextRefusesAMissingRegisterOrSchema()

	/**
	 * Facet schema ids come from the list keys, else from the single schema key, else none.
	 *
	 * @return void
	 */
	public function testFacetSchemaIdsFallBackFromListToSingleSchema(): void {
		$this->assertSame([1, 2], $this->call('facetSchemaIds', [['@self' => ['schemas' => [1, 2], 'schema' => 9]]]));
		$this->assertSame([3], $this->call('facetSchemaIds', [['_schemas' => [3]]]));
		$this->assertSame([5], $this->call('facetSchemaIds', [['@self' => ['schema' => 5]]]));
		$this->assertSame([6], $this->call('facetSchemaIds', [['_schema' => 6]]));
		$this->assertSame([7], $this->call('facetSchemaIds', [['schema' => 7]]));
		$this->assertSame([], $this->call('facetSchemaIds', [[]]));
		$this->assertSame([], $this->call('facetSchemaIds', [['_schemas' => 'x']]));
	}//end testFacetSchemaIdsFallBackFromListToSingleSchema()
}//end class
