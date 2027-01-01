<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\SaveObject\RelationPropertyShape;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * RelationPropertyShape::targetSchemaId and ImportedSchema::toSchemaArray, which no test covered.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationPropertyShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading::class)]
class SchemaShapeHelpersDirectTest extends TestCase {

	public function testANumericRefIsTheTargetSchema(): void {
		$this->assertSame(12, (new RelationPropertyShape(['$ref' => 12]))->targetSchemaId());
		$this->assertSame(12, (new RelationPropertyShape(['$ref' => '12']))->targetSchemaId());
	}//end testANumericRefIsTheTargetSchema()

	public function testAnArraysItemsRefIsTheTargetSchema(): void {
		$this->assertSame(7, (new RelationPropertyShape(['type' => 'array', 'items' => ['$ref' => '7']]))->targetSchemaId());
	}//end testAnArraysItemsRefIsTheTargetSchema()

	public function testTheOwnRefWinsOverTheItemsRef(): void {
		$this->assertSame(3, (new RelationPropertyShape(['$ref' => 3, 'items' => ['$ref' => 9]]))->targetSchemaId());
	}//end testTheOwnRefWinsOverTheItemsRef()

	public function testASlugZeroOrMissingRefHasNoTargetSchema(): void {
		foreach ([['$ref' => 'zaak'], ['$ref' => '1.5'], ['$ref' => 0], ['$ref' => '0'], ['$ref' => '-4'], ['items' => 'x'], []] as $property) {
			$this->assertNull((new RelationPropertyShape($property))->targetSchemaId(), json_encode($property));
		}
	}//end testASlugZeroOrMissingRefHasNoTargetSchema()

	public function testTheSchemaArrayCarriesTheJsonLdAndSourceOverTheBase(): void {
		$schema = new ImportedSchema([
			'heading' => new ImportedSchemaHeading('Zaak', 'Een zaak'),
			'definition' => new ImportedSchemaDefinition(['titel' => ['type' => 'string']], ['@context' => 'https://schema.org']),
			'importSource' => ['url' => 'https://example.org/zaak.json'],
		]);

		$this->assertSame(
			[
				'title' => 'Zaak',
				'description' => 'Een zaak',
				'properties' => ['titel' => ['type' => 'string']],
				'configuration' => ['keep' => true, 'importSource' => ['url' => 'https://example.org/zaak.json'], 'jsonld' => ['@context' => 'https://schema.org']],
			],
			$schema->toSchemaArray(['keep' => true, 'importSource' => 'old'])
		);
	}//end testTheSchemaArrayCarriesTheJsonLdAndSourceOverTheBase()

	public function testNoJsonLdLeavesItOut(): void {
		$schema = new ImportedSchema(['heading' => new ImportedSchemaHeading('T', ''), 'definition' => new ImportedSchemaDefinition([], []), 'importSource' => []]);

		$this->assertSame(['importSource' => []], $schema->toSchemaArray()['configuration']);
	}//end testNoJsonLdLeavesItOut()
}//end class
