<?php

/**
 * Unit test for the provider import over the checked-in fixtures: referenced schemas are fetched
 * through the real guarded fetcher and FetchedReferenceSource, with the fixture transport in place
 * of the network.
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

use OCA\OpenRegister\Service\SchemaImport\Fetch\CredentialHeaders;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FixtureManifest;
use OCA\OpenRegister\Service\SchemaImport\Fetch\GuardedFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\Fetch\RedirectFollower;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchBinding;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportRequest;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;
use OCA\OpenRegister\Service\SchemaImport\ReferencedSchemas;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\FetchedReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The DON api schema imported with its references fetched from the fixtures: an imported
 * reference is created from the fixture document, an allOf parent is read from its fixture, and a
 * reference whose document the upstream does not have stops the import before anything is written.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ProviderSchemaImportFixturesTest extends TestCase {

	/**
	 * The checked-in upstream fixtures.
	 */
	private const FIXTURES = __DIR__ . '/../../../fixtures/schema-import/upstream';

	/**
	 * Where the DON schemas live in the fixtures.
	 */
	private const BASE = 'https://static.developer.overheid.nl/schemas/don/';

	/**
	 * The schema arrays the writer was asked to create.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A fetcher over the fixtures, wired as SchemaFetchBinding wires it.
	 *
	 * @param FixtureManifest $manifest The fixtures.
	 *
	 * @return SchemaDocumentFetcher The fetcher.
	 */
	private function fetcher(FixtureManifest $manifest): SchemaDocumentFetcher {
		$transport = SchemaFetchBinding::transport($manifest, static function (): SchemaFetchTransport {
			throw new RuntimeException('The HTTP transport must not be built in a fixture run.');
		});

		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturn(null);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$store = $this->createMock(originalClassName: SchemaProviderStore::class);
		$store->method('secretFor')->willReturn(null);

		return new SchemaDocumentFetcher(
			follower: new RedirectFollower(
				transport: new GuardedFetchTransport(transport: $transport, urlGuard: SchemaFetchBinding::guard($manifest)),
				credentials: new CredentialHeaders(providers: $store)
			),
			cacheFactory: $factory
		);
	}//end fetcher()

	/**
	 * The service over a fake importer reporting the given schema, a recording writer and the fixture-backed reference batch.
	 *
	 * @param ImportedSchema $reported What the importer reports for the root.
	 *
	 * @return ProviderSchemaImport The subject.
	 */
	private function subject(ImportedSchema $reported): ProviderSchemaImport {
		$manifest = FixtureManifest::load(self::FIXTURES);
		$guard    = SchemaFetchBinding::guard($manifest);
		$batch    = new ReferenceBatch(
			resolver: new RefResolver(urls: new RefUrl(), hosts: new RefHostPolicy(guard: $guard)),
			source: new FetchedReferenceSource(fetcher: $this->fetcher(manifest: $manifest))
		);

		$imports = $this->createMock(originalClassName: ProviderImportService::class);
		$imports->method('preview')->willReturn($reported);

		$writer = $this->createMock(originalClassName: ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(false);
		$writer->method('write')->willReturnCallback(
			function (array $schema): array {
				$this->written[] = $schema;
				return ['id' => count($this->written), 'uuid' => 'u', 'slug' => $schema['slug'], 'register' => null];
			}
		);

		return new ProviderSchemaImport(
			preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()),
			writer: $writer,
			referenced: new ReferencedSchemas(batch: $batch, bound: $this->createMock(originalClassName: BoundSchemaLookup::class))
		);
	}//end subject()

	/**
	 * The DON api schema, referring to the lifecycle and organisation schemas at the given file names.
	 *
	 * @param string $lifecycle The lifecycle schema's file name under the DON base.
	 *
	 * @return ImportedSchema The imported schema.
	 */
	private function donApi(string $lifecycle = 'apilifecycle.json'): ImportedSchema {
		return new ImportedSchema(record: [
			'heading' => new ImportedSchemaHeading(title: 'Api', description: 'An API.'),
			'definition' => new ImportedSchemaDefinition(
				properties: ['name' => ['type' => 'string'], 'organisation' => ['type' => 'string'], 'lifecycle' => ['type' => 'string']],
				jsonld: []
			),
			'importSource' => ['upstream' => ['url' => self::BASE.'api.json', 'iri' => 'https://schemas.developer.overheid.nl/schemas/don/api.json', 'commit' => '9b2c4e1']],
			'references' => [
				['property' => 'organisation', 'ref' => 'organisation.json', 'resolvedUrl' => self::BASE.'organisation.json', 'title' => 'Organisation', 'suggested' => 'bound'],
				['property' => 'lifecycle', 'ref' => $lifecycle, 'resolvedUrl' => self::BASE.$lifecycle, 'title' => 'Lifecycle', 'suggested' => 'imported'],
			],
		]);
	}//end donApi()

	/**
	 * A request to import the DON api schema with a reference plan.
	 *
	 * @param array<string, array<string, string>> $plan The reference plan.
	 *
	 * @return ProviderImportRequest The request.
	 */
	private function request(array $plan): ProviderImportRequest {
		$don    = (new SchemaProviderPresets())->get('don');
		$source = new SourceReference(provider: $don, reference: 'api');
		return new ProviderImportRequest(source: $source, options: ImportOptions::fromArray(payload: ['referencePlan' => $plan]));
	}//end request()

	/**
	 * Scenario "A reference to an already imported schema is bound", over the fixtures: the
	 * imported lifecycle is created from its fixture document before the root, and the root binds
	 * the organisation and refers to the new lifecycle.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testAnImportedReferenceIsCreatedFromItsFixtureDocument(): void {
		$plan   = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'imported']];
		$result = $this->subject(reported: $this->donApi())->import(request: $this->request(plan: $plan), userId: 'sanne');

		$this->assertSame(expected: 200, actual: $result->httpStatus());
		$this->assertCount(expectedCount: 2, haystack: $this->written);

		[$lifecycle, $api] = $this->written;
		$this->assertSame(expected: 'Lifecycle', actual: $lifecycle['title']);
		$this->assertSame(expected: 'The date the API was deprecated.', actual: $lifecycle['properties']['deprecated']['description']);
		$this->assertSame(expected: self::BASE.'apilifecycle.json', actual: $lifecycle['configuration']['importSource']['upstream']['url']);
		$this->assertSame(expected: ['status', 'deprecated'], actual: array_keys($lifecycle['properties']));
		$this->assertSame(expected: ['design', 'active', 'deprecated', 'retired'], actual: $lifecycle['properties']['status']['enum']);
		$this->assertSame(expected: self::BASE.'apilifecycle.json', actual: $lifecycle['source']);
		$this->assertSame(expected: 'don', actual: $lifecycle['configuration']['importSource']['provider']);
		$this->assertSame(expected: $lifecycle['slug'], actual: $api['properties']['lifecycle']['$ref']);
		$this->assertSame(expected: 'don-organisation', actual: $api['properties']['organisation']['$ref']);
		$this->assertSame(expected: 'Api', actual: $api['title']);
	}//end testAnImportedReferenceIsCreatedFromItsFixtureDocument()

	/**
	 * A reference to a document the upstream does not have fails as unreachable, and nothing is
	 * written: the batch is all or nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testAReferenceTheUpstreamLacksWritesNothing(): void {
		$plan = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'imported']];

		try {
			$this->subject(reported: $this->donApi(lifecycle: 'missing.json'))->import(request: $this->request(plan: $plan), userId: 'sanne');
			$this->fail(message: 'Expected the missing reference to stop the import.');
		} catch (SchemaFetchException $e) {
			$this->assertSame(expected: 'provider_unreachable', actual: $e->errorCode);
		}

		$this->assertSame(expected: [], actual: $this->written);
	}//end testAReferenceTheUpstreamLacksWritesNothing()

}//end class
