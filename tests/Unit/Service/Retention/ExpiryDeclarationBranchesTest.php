<?php

/**
 * ExpiryDeclaration: the branches of reading a block, the per-object action and the expiry stamp.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Retention\ExpiryDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An empty action field, a schema without configuration, a non-string action
 * value, the fault messages of names that are no property, and a null expiry.
 */
#[CoversClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ExpiryDeclarationBranchesTest extends TestCase {

	/**
	 * A schema with the given expiry block.
	 *
	 * @param array $block The expiry block.
	 *
	 * @return Schema
	 */
	private static function schema(array $block): Schema {
		$schema = new Schema();
		$schema->setProperties(['reference' => [], 'method' => []]);
		$schema->setConfiguration(['x-openregister' => ['expiry' => $block]]);
		return $schema;
	}//end schema()

	/**
	 * An empty action field is no property, so the block is refused; without one the keep list is read as strings.
	 *
	 * @return void
	 */
	public function testAnEmptyActionFieldIsRefused(): void {
		$this->assertNull(ExpiryDeclaration::of(schema: self::schema(['action' => 'archive', 'actionField' => ''])));

		$declaration = ExpiryDeclaration::of(schema: self::schema(['action' => 'archive', 'keep' => ['reference']]));
		$this->assertNotNull($declaration);
		$this->assertNull($declaration->actionField);
		$this->assertSame(['reference'], $declaration->keep);
		$this->assertSame('archive', $declaration->actionFor(data: ['method' => 'delete']));
	}//end testAnEmptyActionFieldIsRefused()

	/**
	 * A schema without an annotation, or with a non-array one, has not opted in.
	 *
	 * @return void
	 */
	public function testASchemaWithoutTheAnnotationHasNoDeclaration(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister' => 'expiry']);
		$this->assertNull(ExpiryDeclaration::of(schema: $schema));
		$this->assertNull(ExpiryDeclaration::rawBlock(configuration: null));
		$this->assertNull(ExpiryDeclaration::rawBlock(configuration: ['x-openregister' => ['other' => true]]));
	}//end testASchemaWithoutTheAnnotationHasNoDeclaration()

	/**
	 * A non-string action value, or an unknown one, falls back to the default.
	 *
	 * @return void
	 */
	public function testANonStringActionValueFallsBackToTheDefault(): void {
		$declaration = ExpiryDeclaration::of(schema: self::schema(['action' => 'delete', 'actionField' => 'method']));

		$this->assertSame('method', $declaration?->actionField);
		$this->assertSame('delete', $declaration?->actionFor(data: ['method' => ['anonymise']]));
		$this->assertSame('delete', $declaration?->actionFor(data: ['method' => 7]));
		$this->assertSame('anonymise', $declaration?->actionFor(data: ['method' => 'anonymise']));
	}//end testANonStringActionValueFallsBackToTheDefault()

	/**
	 * Every kept name and action field that is no property is named in a fault.
	 *
	 * @return void
	 */
	public function testNamesThatAreNoPropertyAreFaults(): void {
		$properties = ['reference' => []];

		$this->assertSame(
			[
				'expiry.keep names "state", which is not a property of this schema.',
				'expiry.keep names "array", which is not a property of this schema.',
				'expiry.actionField names "1", which is not a property of this schema.',
			],
			ExpiryDeclaration::faults(block: ['action' => 'delete', 'keep' => ['reference', 'state', []], 'actionField' => true], properties: $properties)
		);
		$this->assertSame([], ExpiryDeclaration::faults(block: ['action' => 'delete', 'keep' => ['reference'], 'actionField' => 'reference'], properties: $properties));
		$this->assertSame(
			['expiry.keep must be a list of property names.'],
			ExpiryDeclaration::faults(block: ['action' => 'delete', 'keep' => ['a' => 'reference']], properties: $properties)
		);
	}//end testNamesThatAreNoPropertyAreFaults()

	/**
	 * A null expiry clears it; a date-only value is stored as midnight.
	 *
	 * @return void
	 */
	public function testANullExpiryClearsAndADateIsStored(): void {
		$schema = self::schema(['action' => 'delete']);
		$object = new ObjectEntity();

		ExpiryDeclaration::stampRequestedExpiry(schema: $schema, object: $object, selfData: ['expires' => ' 2026-12-31 ']);
		$this->assertSame('2026-12-31 00:00:00', $object->getExpires()?->format('Y-m-d H:i:s'));

		ExpiryDeclaration::stampRequestedExpiry(schema: $schema, object: $object, selfData: ['expires' => null]);
		$this->assertNull($object->getExpires());
	}//end testANullExpiryClearsAndADateIsStored()
}//end class
