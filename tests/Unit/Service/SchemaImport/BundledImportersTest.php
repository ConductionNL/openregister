<?php

/**
 * Unit test for BundledImporters.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\BundledImporters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\BundledImporters::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmImporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SchemaOrgImporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot::class)]
class BundledImportersTest extends TestCase {

	public function testBundledBuildsSchemaOrgThenGgmOverTheShippedSnapshots(): void {
		$importers = BundledImporters::bundled();

		$this->assertSame(['schema.org', 'ggm'], array_map(fn ($importer) => $importer->dialect(), $importers));
		$this->assertStringStartsNotWith('schemaorg-unknown', $importers[0]->snapshotVersion());
		$this->assertStringStartsNotWith('ggm-unknown', $importers[1]->snapshotVersion());
	}

	public function testARootWithoutVersionFilesFallsBackToUnknown(): void {
		$importers = BundledImporters::at(sys_get_temp_dir() . '/or-bundled-importers-missing');

		$this->assertSame('schemaorg-unknown', $importers[0]->snapshotVersion());
		$this->assertSame('ggm', $importers[1]->dialect());
	}

	public function testAVersionFileWithoutAVersionStringFallsBackToUnknown(): void {
		$root = sys_get_temp_dir() . '/or-bundled-importers-' . bin2hex(random_bytes(4));
		mkdir($root . '/schemaorg', 0777, true);
		mkdir($root . '/ggm', 0777, true);
		file_put_contents($root . '/schemaorg/version.json', '{"version": 29}');
		file_put_contents($root . '/ggm/version.json', '{"version": ');

		try {
			$importers = BundledImporters::at($root);
		} finally {
			array_map('unlink', [$root . '/schemaorg/version.json', $root . '/ggm/version.json']);
			array_map('rmdir', [$root . '/schemaorg', $root . '/ggm', $root]);
		}

		$this->assertSame('schemaorg-unknown', $importers[0]->snapshotVersion());
		$this->assertSame('ggm', $importers[1]->dialect());
	}
}
