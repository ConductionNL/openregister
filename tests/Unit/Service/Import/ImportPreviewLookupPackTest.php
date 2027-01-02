<?php

/**
 * A saved column mapping is applied only when it fits the schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Import\ImportPreviewLookup;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportSavedMappings;
use OCA\OpenRegister\Service\Import\ImportPreviewTargets;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\ImportPreviewLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\SchemaMappingCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MigrationPack::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewMatching::class)]
#[UsesClass(ImportSavedMappings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\ImportPreviewTargets::class)]
final class ImportPreviewLookupPackTest extends TestCase {

	/**
	 * The lookup over a pack store that answers the given definition, or nothing.
	 *
	 * @param array<string, mixed>|null $definition The saved mapping, or null when none is stored.
	 *
	 * @return ImportPreviewLookup The lookup.
	 */
	private function lookup(?array $definition): ImportPreviewLookup {
		$packs = $this->createMock(MigrationPackService::class);
		if ($definition === null) {
			$packs->method('findByPackSlug')->willThrowException(new DoesNotExistException('none'));
		} else {
			$pack = new MigrationPack();
			$pack->setDefinition((string)json_encode($definition));
			$packs->method('findByPackSlug')->with('brp-personen')->willReturn($pack);
		}

		return new ImportPreviewLookup(
			targets: new ImportPreviewTargets(
				registers: $this->createMock(RegisterMapperInterface::class),
				schemas: $this->createMock(SchemaMapperInterface::class),
				validateObject: $this->createMock(ObjectWriterInterface::class),
				objectService: $this->createMock(ObjectOperationsInterface::class)
			),
			matching: new ImportPreviewMatching(
				matchResolver: $this->createMock(MatchResolver::class),
				mappings: new ImportSavedMappings($this->createMock(MappingEngine::class), $packs),
				importService: $this->createMock(ImportService::class)
			)
		);
	}//end lookup()

	/**
	 * The schema the mapping is applied against: `geboortenaam` no longer exists on it.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['naam' => ['type' => 'string'], 'geboortedatum' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	/**
	 * A mapping naming a property the schema no longer has is refused, naming that property.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-an-unknown-property-is-refused
	 *
	 * @return void
	 */
	public function testAMappingOntoAPropertyTheSchemaLostIsRefusedNamingIt(): void {
		$definition = ['fieldMappings' => [['source' => 'Naam', 'target' => 'naam'], ['source' => 'Geboortenaam', 'target' => 'geboortenaam']]];

		try {
			$this->lookup(definition: $definition)->pack(packSlug: 'brp-personen', schema: $this->schema());
			$this->fail('a mapping onto a missing property was applied');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('Column mapping "brp-personen" maps onto a property the schema does not have: geboortenaam.', $e->getMessage());
		}
	}//end testAMappingOntoAPropertyTheSchemaLostIsRefusedNamingIt()

	/**
	 * A mapping that fits the schema is handed back as stored.
	 *
	 * @return void
	 */
	public function testAFittingMappingIsApplied(): void {
		$definition = ['fieldMappings' => [['source' => 'Naam', 'target' => 'naam']]];

		$this->assertSame($definition, $this->lookup(definition: $definition)->pack(packSlug: 'brp-personen', schema: $this->schema()));
	}//end testAFittingMappingIsApplied()

	/**
	 * An unknown mapping slug is refused by name.
	 *
	 * @return void
	 */
	public function testAnUnknownMappingIsRefusedByName(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Column mapping "brp-personen" was not found.');

		$this->lookup(definition: null)->pack(packSlug: 'brp-personen', schema: $this->schema());
	}//end testAnUnknownMappingIsRefusedByName()
}//end class
