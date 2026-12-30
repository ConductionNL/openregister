<?php

/**
 * MaterialisedReferenceReads: the target fields a schema's materialised calculations read, by the field that points at the target.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\MaterialisedReferenceReads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\MaterialisedReferenceReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Calculation\PropertyCalculations::class)]
class MaterialisedReferenceReadsTest extends TestCase {

	/**
	 * The target schema: a case type.
	 *
	 * @return Schema
	 */
	private static function target(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setUuid('type-uuid');
		$schema->setSlug('caseType');
		return $schema;
	}//end target()

	/**
	 * A schema with these references and calculations.
	 *
	 * @param array<string, mixed> $references   The `x-openregister-references` block.
	 * @param array<string, mixed> $calculations The `x-openregister-calculations` block.
	 *
	 * @return Schema
	 */
	private static function reader(array $references, array $calculations): Schema {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('case');
		$schema->setProperties(['caseType' => ['type' => 'string'], 'parentType' => ['type' => 'string']]);
		$schema->setConfiguration(['x-openregister-references' => $references, 'x-openregister-calculations' => $calculations]);
		return $schema;
	}//end reader()

	/**
	 * A materialised calculation reading `@ref.<ref>.<field>`.
	 *
	 * @param string $read  The `@ref.<ref>.<field>` it reads.
	 * @param array  $extra Further keys of the declaration.
	 *
	 * @return array<string, mixed>
	 */
	private static function reading(string $read, array $extra=[]): array {
		return ['materialise' => true, 'expression' => ['ne' => [['prop' => $read], null]]] + $extra;
	}//end reading()

	/**
	 * Each pointing field lists the target fields read through it, once each, matched by slug, id or uuid.
	 *
	 * @return void
	 */
	public function testEachPointingFieldListsTheFieldsReadThroughIt(): void {
		$schema = self::reader(
			references: [
				'type'   => ['schema' => 'CaseType', 'mode' => 'relatedObject', 'field' => 'caseType'],
				'parent' => ['schema' => 'type-uuid', 'mode' => 'relatedObject', 'field' => 'parentType'],
			],
			calculations: [
				'a' => self::reading(read: '@ref.type.startableFlows'),
				'b' => self::reading(read: '@ref.type.startableFlows'),
				'c' => self::reading(read: '@ref.type.title'),
				'd' => self::reading(read: '@ref.parent.code'),
			]
		);

		$this->assertSame(
			['caseType' => ['startableFlows', 'title'], 'parentType' => ['code']],
			(new MaterialisedReferenceReads())->dependencies(schema: $schema, target: self::target())
		);
	}//end testEachPointingFieldListsTheFieldsReadThroughIt()

	/**
	 * A disabled or unmaterialised calculation, another schema, another mode or a field without reads add nothing.
	 *
	 * @return void
	 */
	public function testOnlyEnabledMaterialisedReadsOfRelatedObjectReferencesToTheTargetCount(): void {
		$schema = self::reader(
			references: [
				'type'  => ['schema' => 'caseType', 'mode' => 'relatedObject', 'field' => 'caseType'],
				'other' => ['schema' => 'person', 'mode' => 'relatedObject', 'field' => 'parentType'],
				'list'  => ['schema' => 'caseType', 'mode' => 'aggregate', 'field' => 'parentType'],
			],
			calculations: [
				'off'    => self::reading(read: '@ref.type.title', extra: ['enabled' => false]),
				'live'   => ['materialise' => false, 'expression' => ['prop' => '@ref.type.code']],
				'person' => self::reading(read: '@ref.other.name'),
				'agg'    => self::reading(read: '@ref.list.count'),
			]
		);

		$this->assertSame([], (new MaterialisedReferenceReads())->dependencies(schema: $schema, target: self::target()));
	}//end testOnlyEnabledMaterialisedReadsOfRelatedObjectReferencesToTheTargetCount()

	/**
	 * A schema without references reads nothing of the target.
	 *
	 * @return void
	 */
	public function testASchemaWithoutReferencesReadsNothing(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-references' => 'not a map']);

		$this->assertSame([], (new MaterialisedReferenceReads())->dependencies(schema: $schema, target: self::target()));
	}//end testASchemaWithoutReferencesReadsNothing()
}//end class
