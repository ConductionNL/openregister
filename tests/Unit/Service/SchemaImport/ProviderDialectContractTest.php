<?php

/**
 * Unit test for the provider-based dialect importer contract (L1.4).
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

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\DialectDetector;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProbeResult;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportService;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The importer contract of design.md section 3.2: probe, browse, import against a provider, upstreamVersion.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\BrowseQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\BrowseResult::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ProbeResult::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\UpstreamVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SnapshotDialectImporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SourceReference::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ImportOptions::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\SchemaImportService::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\ProviderImportService::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\PresetDialectAliases::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\SchemaOrgImporter::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\GgmImporter::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\BundledImporters::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\SchemaOrgSnapshot::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\GgmUploadImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\DialectDetector::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge::class)]
class ProviderDialectContractTest extends TestCase {

	private function service(): SchemaImportService {
		return new SchemaImportService(new DialectDetector(), new ThreeWayMerge());
	}

	private function providers(): ProviderImportService {
		return new ProviderImportService($this->service());
	}

	private function preset(string $id): SchemaProvider {
		$provider = (new SchemaProviderPresets())->get($id);
		$this->assertNotNull($provider);
		return $provider;
	}

	public function testBrowseQueryReadsRequestParametersAndPagesFromOne(): void {
		$query = BrowseQuery::fromArray(['q' => ' persoon ', 'path' => '/99 Kern/BAG/', 'page' => '3']);

		$this->assertSame('persoon', $query->query);
		$this->assertSame('99 Kern/BAG', $query->path);
		$this->assertSame(3, $query->page);
		$this->assertSame(100, $query->offset());
	}

	public function testBrowseQueryReadsGarbageAsTheFirstPageOfTheRoot(): void {
		$query = BrowseQuery::fromArray(['q' => ['x'], 'path' => null, 'page' => 'abc']);

		$this->assertSame('', $query->query);
		$this->assertSame('', $query->path);
		$this->assertSame(1, $query->page);
		$this->assertSame(1, (new BrowseQuery(['page' => -4]))->page);
	}

	public function testBrowseResultPagesAnInMemoryListAndSaysWhenMoreFollow(): void {
		$candidates = [];
		for ($i = 0; $i < 120; $i++) {
			$candidates[] = ['id' => 'c' . $i];
		}

		$version = new UpstreamVersion(['version' => '30.1', 'url' => 'https://schema.org/version/30.1/']);
		$second = (new BrowseQuery(['page' => 2]))->pageOf($candidates, $version);
		$third = (new BrowseQuery(['page' => 3]))->pageOf($candidates, $version);

		$this->assertSame('c50', $second->items[0]['id']);
		$this->assertCount(50, $second->items);
		$this->assertTrue($second->hasMore);
		$this->assertCount(20, $third->items);
		$this->assertFalse($third->hasMore);
		$this->assertSame(
			['items' => $third->items, 'upstreamVersion' => ['version' => '30.1', 'url' => 'https://schema.org/version/30.1/'], 'q' => '', 'path' => '', 'page' => 3, 'hasMore' => false],
			$third->toArray()
		);
	}

	public function testUpstreamVersionLeavesOutWhatTheProviderCannotGive(): void {
		$this->assertSame(['version' => 'v3.0.0'], (new UpstreamVersion(['version' => 'v3.0.0']))->toArray());
		$this->assertSame(
			['version' => '2026-12-16', 'url' => 'https://example.org/a', 'etag' => '"x"', 'commit' => '9b2c4e1', 'fetchedAt' => '2026-12-22T10:04:11+00:00'],
			(new UpstreamVersion(['version' => '2026-12-16', 'url' => 'https://example.org/a', 'etag' => '"x"', 'commit' => '9b2c4e1', 'fetchedAt' => '2026-12-22T10:04:11+00:00']))->toArray()
		);
	}

	public function testProbeResultIsAnsweredAsReachableMessageAndDetail(): void {
		$this->assertSame(
			['reachable' => false, 'message' => 'Check the API key.', 'detail' => ['status' => 401]],
			(new ProbeResult(['reachable' => false, 'message' => 'Check the API key.', 'detail' => ['status' => 401]]))->toArray()
		);
	}

	public function testImportOptionsReadTheWizardFieldsAndLeaveUndecidedReferencesOut(): void {
		$options = ImportOptions::fromArray([
			'include' => ['title', '', 7, 'summary'],
			'referencePlan' => [
				'organisation' => ['mode' => 'imported'],
				'lifecycle' => ['mode' => 'bound', 'schema' => 'api-lifecycle'],
				'contact' => ['mode' => 'later'],
				'owner' => 'imported',
				3 => ['mode' => 'inline'],
			],
			'slug' => ' don-api ',
			'title' => '   ',
			'targetRegister' => '12',
		]);

		$this->assertSame(['title', 'summary'], $options->include);
		$this->assertSame(['organisation' => ['mode' => 'imported'], 'lifecycle' => ['mode' => 'bound', 'schema' => 'api-lifecycle']], $options->referencePlan);
		$this->assertSame('don-api', $options->slug);
		$this->assertNull($options->title);
		$this->assertSame(12, $options->targetRegister);
		$this->assertSame([], ImportOptions::fromArray(['include' => 'title', 'referencePlan' => 'x'])->include);
	}

	public function testThePresetProvidersAreProbedThroughTheirDialectsImporter(): void {
		$probe = $this->providers()->probe($this->preset('schemaorg'));

		$this->assertTrue($probe->reachable);
		$this->assertStringContainsString('Schema.org', $probe->message);
		$this->assertArrayHasKey('upstreamVersion', $probe->detail);
		$this->assertTrue($this->providers()->probe($this->preset('ggm'))->reachable);
	}

	public function testBrowsingAPresetCarriesItsUpstreamVersionAndDocumentUrl(): void {
		$result = $this->providers()->browse($this->preset('schemaorg'), new BrowseQuery(['query' => 'person']));

		$this->assertNotEmpty($result->items);
		$this->assertSame('https://schema.org/version/latest/schemaorg-current-https.jsonld', $result->upstreamVersion->url);
		$this->assertNotSame('', $result->upstreamVersion->version);
		$this->assertSame('ZAAK', $this->providers()->browse($this->preset('ggm'), new BrowseQuery(['query' => 'zaak']))->items[0]['id']);
	}

	public function testAPreviewCarriesTheProvidersLicence(): void {
		$imported = $this->providers()->preview(new SourceReference($this->preset('ggm'), 'ZAAK'), new ImportOptions([]));

		$this->assertSame('EUPL-1.2', $imported->license['spdx']);
		$this->assertSame([], $imported->warnings);
		$this->assertSame([], $imported->references);
		$this->assertSame('CC-BY-SA-3.0', $this->providers()->preview(new SourceReference($this->preset('schemaorg'), 'Person'), new ImportOptions([]))->license['spdx']);
	}

	public function testAProviderWhoseDialectHasNoImporterIsRefusedWith404(): void {
		$provider = new SchemaProvider(['id' => 'custom', 'preset' => null, 'kind' => 'openapi-document', 'dialect' => 'openapi', 'title' => 'Petstore', 'enabled' => true, 'config' => [], 'license' => []]);

		try {
			$this->providers()->upstreamVersion($provider);
			$this->fail('expected a refusal');
		} catch (SchemaImportException $exception) {
			$this->assertSame(404, $exception->getHttpStatus());
		}
	}

	public function testTheDeprecatedDialectRoutesAliasOntoThePresetProvider(): void {
		$service = $this->service();
		$info = $service->snapshotInfo('ggm');
		$browse = $this->providers()->browse($this->preset('ggm'), new BrowseQuery(['query' => 'zaak']));

		$this->assertSame('ggm', $info['dialect']);
		$this->assertSame($info['snapshotVersion'], $info['upstreamVersion']['version']);
		$this->assertSame($browse->items, $service->discover('ggm', 'zaak')['results']);
	}
}
