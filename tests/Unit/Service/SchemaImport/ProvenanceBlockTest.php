<?php

/**
 * Unit test for the provenance block of a provider import (L1.7).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ProvenanceBlock;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Provenance: a provider import records dialect, provider, reference, upstream, licence, who and
 * when, the chosen properties and the reference plan; the schema's source is upstream.url.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#requirement-imported-schemas-must-record-provenance-and-support-guarded-update-from-source
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ProvenanceBlock::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
class ProvenanceBlockTest extends TestCase {

	private const URL = 'https://static.developer.overheid.nl/schemas/don/api';

	/**
	 * @return array<string, mixed>
	 */
	private function donBlock(): array {
		$provider = (new SchemaProviderPresets())->get('don');
		$this->assertNotNull($provider);
		return (new ProvenanceBlock())->build($provider, [
			'reference' => self::URL,
			'upstream' => ['url' => self::URL, 'iri' => 'https://schemas.developer.overheid.nl/schemas/don/api', 'version' => '2026-12-16', 'commit' => '9b2c4e1', 'etag' => '', 'token' => 'secret', 'fetchedAt' => '2026-12-22T10:04:11+00:00'],
			'importedAt' => '2026-12-22T10:04:12+00:00',
			'importedBy' => 'sanne',
			'include' => ['contact', 'title'],
			'references' => ['organisation' => ['mode' => 'imported', 'schema' => 'don-organisation']],
			'baseline' => ['title' => ['type' => 'string']],
			'secret' => 'never',
		]);
	}

	public function testADonImportRecordsItsProvenance(): void {
		$block = $this->donBlock();

		$this->assertSame('json-schema', $block['dialect']);
		$this->assertSame('don', $block['provider']);
		$this->assertSame(['url', 'iri', 'version', 'commit', 'fetchedAt'], array_keys($block['upstream']));
		$this->assertSame('EUPL-1.2', $block['license']['spdx']);
		$this->assertSame('2026-12-22T10:04:12+00:00', $block['importedAt']);
		$this->assertSame('sanne', $block['importedBy']);
		$this->assertArrayNotHasKey('secret', $block);
		$this->assertSame(['contact', 'title'], $block['include']);
		$this->assertSame('don-organisation', $block['references']['organisation']['schema']);
		$this->assertSame(['at' => '2026-12-22T10:04:12+00:00', 'upstreamVersion' => '2026-12-16', 'updateAvailable' => false], $block['lastCheck']);
		$this->assertStringNotContainsString('secret', (string) json_encode($block));
	}

	/**
	 * Scenario: schema.org attribution is recorded.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md
	 *
	 * @return void
	 */
	public function testSchemaOrgAttributionIsRecorded(): void {
		$provider = (new SchemaProviderPresets())->get('schemaorg');
		$this->assertNotNull($provider);
		$block = (new ProvenanceBlock())->build($provider, ['reference' => 'Person', 'upstream' => ['url' => 'https://schema.org/version/30.1/', 'version' => '30.1']]);

		$this->assertSame('schemaorg', $block['provider']);
		$this->assertSame('CC-BY-SA-3.0', $block['license']['spdx']);
		$this->assertStringContainsString('Schema.org', $block['license']['attribution']);
	}

	public function testTheIriIsLeftOutWhenItEqualsTheUrl(): void {
		$provider = (new SchemaProviderPresets())->get('ggm');
		$this->assertNotNull($provider);
		$block = (new ProvenanceBlock())->build($provider, ['upstream' => ['url' => self::URL, 'iri' => self::URL, 'version' => 'v3.0.0']]);

		$this->assertSame(['url' => self::URL, 'version' => 'v3.0.0'], $block['upstream']);
		$this->assertSame('ggm', $block['provider']);
	}

	public function testTheSchemaSourceIsTheUpstreamUrl(): void {
		$schema = (new ImportedSchema(['heading' => new ImportedSchemaHeading('Api', ''), 'definition' => new ImportedSchemaDefinition([], []), 'importSource' => $this->donBlock()]))->toSchemaArray();

		$this->assertSame(self::URL, $schema['source']);
		$this->assertSame('don', $schema['configuration']['importSource']['provider']);
	}

	public function testASnapshotImportKeepsNoSource(): void {
		$schema = (new ImportedSchema(['heading' => new ImportedSchemaHeading('Thing', ''), 'definition' => new ImportedSchemaDefinition([], []), 'importSource' => ['dialect' => 'schema.org', 'snapshotVersion' => '27.01']]))->toSchemaArray();

		$this->assertArrayNotHasKey('source', $schema);
		$this->assertNull((new ProvenanceBlock())->sourceUrl(['upstream' => ['url' => '']]));
	}
}
