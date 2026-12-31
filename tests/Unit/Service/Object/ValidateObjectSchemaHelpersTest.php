<?php

/**
 * ValidateObject schema helpers: non-string references, non-object property and child schemas,
 * a schema without union, and the property a refusal names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\ValidateObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ValidateObject::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
final class ValidateObjectSchemaHelpersTest extends TestCase {

	/**
	 * Invoke a private method on a validator built without collaborators.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$validator = (new \ReflectionClass(ValidateObject::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(ValidateObject::class, $method))->invokeArgs($validator, $args);
	}//end call()

	/**
	 * A reference that is no string is no relation marker.
	 *
	 * @return void
	 */
	public function testANonStringReferenceIsNoRelationMarker(): void {
		$this->assertFalse($this->call('isRelationMarker', [['$ref' => 'x']]));
		$this->assertTrue($this->call('isRelationMarker', ['#/components/schemas/person']));
	}//end testANonStringReferenceIsNoRelationMarker()

	/**
	 * Property schemas that are no object are passed over when collecting computed properties.
	 *
	 * @return void
	 */
	public function testNonObjectPropertySchemasAreNotComputed(): void {
		$schema = (object)['properties' => ['junk' => 'string', 'total' => (object)['calculation' => 'a + b'], 'title' => (object)['type' => 'string']]];

		$this->assertSame(['total'], $this->call('collectComputedProperties', [$schema]));
	}//end testNonObjectPropertySchemasAreNotComputed()

	/**
	 * Child schemas that are no object are skipped; a nullable nested one is widened to accept null.
	 *
	 * @return void
	 */
	public function testNonObjectChildrenAreSkippedWhenAllowingNull(): void {
		$nested = (object)['type' => 'string', 'nullable' => true];
		$schema = (object)['anyOf' => ['junk', $nested]];

		$this->call('allowNullBeneath', [$schema]);

		$this->assertSame('junk', $schema->anyOf[0]);
		$this->assertNotEquals((object)['type' => 'string', 'nullable' => true], $nested);
	}//end testNonObjectChildrenAreSkippedWhenAllowingNull()

	/**
	 * A schema without any union gets no null branch.
	 *
	 * @return void
	 */
	public function testASchemaWithoutUnionGetsNoNullBranch(): void {
		$schema = (object)['type' => 'string'];

		$this->call('addNullBranch', [$schema]);

		$this->assertEquals((object)['type' => 'string'], $schema);
	}//end testASchemaWithoutUnionGetsNoNullBranch()

	/**
	 * A refusal that names its property keeps it, without a keyword.
	 *
	 * @return void
	 */
	public function testARefusalNamingItsPropertyKeepsIt(): void {
		$refusal = new class('title is read-only') extends ValidationException {
			/**
			 * The refused property.
			 *
			 * @return string
			 */
			public function getProperty(): string {
				return 'title';
			}
		};

		$this->assertSame(['keyword' => null, 'property' => 'title'], $this->call('entryIdentity', [$refusal]));
	}//end testARefusalNamingItsPropertyKeepsIt()
}//end class
