<?php

/**
 * Unit test for the snapshot provenance repair step (L1.9).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Repair\MigrateImportSourceSnapshots;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\SnapshotProvenanceMigration;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-SIE-009: a snapshot-era schema is migrated once; baseline and reference are kept.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
 */
#[CoversClass(\OCA\OpenRegister\Repair\MigrateImportSourceSnapshots::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\SnapshotProvenanceMigration::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\PresetDialectAliases::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmUploadImport::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MigrateImportSourceSnapshotsTest extends TestCase {

	private const BASELINE = ['name' => ['type' => 'string']];

	private function schema(string $slug, array $importSource): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setConfiguration(['importSource' => $importSource, 'other' => 'kept']);
		return $schema;
	}

	private function migration(): SnapshotProvenanceMigration {
		return new SnapshotProvenanceMigration(new SchemaProviderPresets());
	}

	public function testASnapshotEraSchemaIsMigratedAndTheSecondRunChangesNothing(): void {
		$person  = $this->schema('person', ['dialect' => 'schema.org', 'reference' => 'https://schema.org/Person', 'snapshotVersion' => 'schemaorg-current-https-27.01', 'baseline' => self::BASELINE]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([$person]);
		$schemas->expects($this->once())->method('update')->with($person)->willReturnArgument(0);
		$step = new MigrateImportSourceSnapshots($schemas, $this->migration());

		$step->run($this->createMock(IOutput::class));
		$step->run($this->createMock(IOutput::class));

		$block = $person->getConfiguration()['importSource'];
		$this->assertSame('schemaorg', $block['provider']);
		$this->assertSame('27.01', $block['upstream']['version']);
		$this->assertSame('CC-BY-SA-3.0', $block['license']['spdx']);
		$this->assertSame(self::BASELINE, $block['baseline']);
		$this->assertSame('https://schema.org/Person', $block['reference']);
		$this->assertSame('kept', $person->getConfiguration()['other']);
	}

	public function testAGgmSnapshotPointsAtTheRepository(): void {
		$block = $this->migration()->migrate(['dialect' => 'ggm', 'reference' => 'INGESCHREVEN_PERSOON', 'snapshotVersion' => '2.2.0']);

		$this->assertNotNull($block);
		$this->assertSame('ggm', $block['provider']);
		$this->assertSame('2.2.0', $block['upstream']['version']);
		$this->assertSame('https://github.com/Gemeente-Delft/Gemeentelijk-Gegevensmodel', $block['upstream']['url']);
		$this->assertSame('EUPL-1.2', $block['license']['spdx']);
	}

	public function testBlocksWithAProviderOrWithoutASnapshotAreLeftAlone(): void {
		$this->assertNull($this->migration()->migrate(['dialect' => 'json-schema', 'provider' => 'don', 'snapshotVersion' => 'x']));
		$this->assertNull($this->migration()->migrate(['dialect' => 'schema.org', 'reference' => 'https://schema.org/Person']));
		$this->assertNull($this->migration()->migrate(['dialect' => 'unknown', 'snapshotVersion' => '1.0']));
	}

	public function testASaveFailureIsReportedAndTheStepGoesOn(): void {
		$first   = $this->schema('a', ['dialect' => 'ggm', 'snapshotVersion' => '2.2.0']);
		$second  = $this->schema('b', ['dialect' => 'ggm', 'snapshotVersion' => '2.2.0']);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([$first, $second]);
		$schemas->expects($this->exactly(2))->method('update')->willReturnCallback(
			static fn (Schema $schema): Schema => $schema->getSlug() === 'a' ? throw new RuntimeException('locked') : $schema
		);
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with($this->stringContains('Schema a kept its snapshot provenance: locked'));
		$output->expects($this->once())->method('info')->with('1 imported schema(s) now name their schema provider.');

		(new MigrateImportSourceSnapshots($schemas, $this->migration()))->run($output);
	}
}
