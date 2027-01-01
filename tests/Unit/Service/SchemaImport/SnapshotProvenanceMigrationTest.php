<?php

/**
 * A snapshot-era importSource block gains its provider, upstream and licence.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\SnapshotProvenanceMigration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
 */
#[CoversClass(SnapshotProvenanceMigration::class)]
#[UsesClass(SchemaProviderPresets::class)]
#[UsesClass(SchemaProvider::class)]
class SnapshotProvenanceMigrationTest extends TestCase {

	private SchemaProviderPresets $presets;

	private SnapshotProvenanceMigration $migration;

	protected function setUp(): void {
		$this->presets   = new SchemaProviderPresets();
		$this->migration = new SnapshotProvenanceMigration($this->presets);
	}

	public function testASchemaOrgSnapshotGainsTheSchemaOrgProviderAndItsRelease(): void {
		$block = ['dialect' => DialectDetector::DIALECT_SCHEMA_ORG, 'snapshotVersion' => 'schemaorg-current-https-27.01', 'baseline' => 'x'];

		$migrated = $this->migration->migrate($block);

		$preset = $this->presets->get('schemaorg');
		$this->assertSame('schemaorg', $migrated['provider']);
		$this->assertSame('27.01', $migrated['upstream']['version']);
		$this->assertSame($preset->license, $migrated['license']);
		$this->assertNotSame('', $migrated['upstream']['url']);
	}

	public function testAGgmSnapshotGainsTheGgmProvider(): void {
		$migrated = $this->migration->migrate(['dialect' => DialectDetector::DIALECT_GGM, 'snapshotVersion' => 'ggm-3.0.1']);

		$this->assertSame('ggm', $migrated['provider']);
		$this->assertSame('3.0.1', $migrated['upstream']['version']);
	}

	public function testEveryKeyTheBlockAlreadyHasIsKept(): void {
		$block = ['dialect' => DialectDetector::DIALECT_GGM, 'snapshotVersion' => 'ggm-3.0.1', 'baseline' => 'b', 'reference' => 'r'];

		$migrated = $this->migration->migrate($block);

		$this->assertSame('b', $migrated['baseline']);
		$this->assertSame('r', $migrated['reference']);
		$this->assertSame('ggm-3.0.1', $migrated['snapshotVersion']);
	}

	public function testASnapshotVersionWithoutANumberIsUsedAsTheRelease(): void {
		$migrated = $this->migration->migrate(['dialect' => DialectDetector::DIALECT_GGM, 'snapshotVersion' => 'latest']);

		$this->assertSame('latest', $migrated['upstream']['version']);
	}

	public function testABlockThatNeedsNoMigrationGivesNull(): void {
		$this->assertNull($this->migration->migrate(['dialect' => DialectDetector::DIALECT_GGM, 'snapshotVersion' => 'ggm-3.0.1', 'provider' => 'ggm']));
		$this->assertNull($this->migration->migrate(['dialect' => DialectDetector::DIALECT_GGM]));
		$this->assertNull($this->migration->migrate(['dialect' => 'unknown', 'snapshotVersion' => 'x-1']));
		$this->assertNull($this->migration->migrate([]));
	}
}
