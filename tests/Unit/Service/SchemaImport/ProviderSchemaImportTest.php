<?php

/**
 * Unit test for the provider import of one reference (L1.8 import route service).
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

use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchema;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaDefinition;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaHeading;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportRequest;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;
use OCA\OpenRegister\Service\SchemaImport\ReferencedSchemas;
use OCA\OpenRegister\Service\SchemaImport\ReferencePlacement;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceSource;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefHostPolicy;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolver;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefUrl;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use PHPUnit\Framework\TestCase;

/**
 * Import: the reference plan is checked before anything is written, bound references become
 * relations, imported references are created in the same batch (a reference back to the root
 * binds to it), a refused schema is dropped, and the provenance block records the upstream URL
 * as the schema's source.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ProviderSchemaImportTest extends TestCase {

	/**
	 * The schema arrays the writer was asked to create.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * A schema the fake importer reports instead of the DON api schema.
	 *
	 * @var ImportedSchema|null
	 */
	private ?ImportedSchema $reported = null;

	/**
	 * The referenced documents the fake source serves, by URL.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $documents = [
		'https://static.developer.overheid.nl/schemas/don/apilifecycle' => [
			'title' => 'Lifecycle',
			'properties' => ['status' => ['type' => 'string'], 'since' => ['type' => 'string', 'format' => 'date']],
			'required' => ['status'],
		],
		'https://static.developer.overheid.nl/schemas/don/organisation' => [
			'title' => 'Organisation',
			'properties' => ['name' => ['type' => 'string']],
		],
	];

	/**
	 * The URLs the fake source was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $fetched = [];

	/**
	 * Serve a referenced document to the batch.
	 *
	 * @param string $url The resolved URL.
	 *
	 * @return RefDocument The document.
	 */
	public function serve(string $url): RefDocument {
		$this->fetched[] = $url;
		$this->assertArrayHasKey($url, $this->documents, 'unexpected fetch '.$url);
		return new RefDocument($this->documents[$url], $url);
	}//end serve()

	/**
	 * The reference batch over the fake source.
	 *
	 * @return ReferencedSchemas The batch.
	 */
	private function referenced(): ReferencedSchemas {
		$guard  = new FetchUrlGuard(static function (string $url): void {
		});
		$source = new class($this) implements ReferenceSource {
			public function __construct(private ProviderSchemaImportTest $test) {
			}

			public function document(SchemaProvider $provider, string $url): RefDocument {
				return $this->test->serve($url);
			}
		};
		$batch = new ReferenceBatch(new RefResolver(new RefUrl(), new RefHostPolicy($guard)), $source);
		return new ReferencedSchemas(batch: $batch, bound: $this->createMock(BoundSchemaLookup::class));
	}//end referenced()

	/**
	 * The DON api schema with its two references, as the importer reports it.
	 *
	 * @return ImportedSchema The imported schema.
	 */
	private function donApi(): ImportedSchema {
		$base = 'https://static.developer.overheid.nl/schemas/don/';
		return new ImportedSchema([
			'heading' => new ImportedSchemaHeading(title: 'Api', description: 'An API.'),
			'definition' => new ImportedSchemaDefinition(
				properties: ['name' => ['type' => 'string'], 'organisation' => ['type' => 'string'], 'lifecycle' => ['type' => 'string']],
				jsonld: []
			),
			'importSource' => ['upstream' => ['url' => $base.'api', 'iri' => 'https://schemas.developer.overheid.nl/schemas/don/api', 'commit' => '9b2c4e1']],
			'references' => [
				['property' => 'organisation', 'ref' => 'organisation', 'resolvedUrl' => $base.'organisation', 'title' => 'Organisation', 'suggested' => 'bound'],
				['property' => 'lifecycle', 'ref' => 'apilifecycle', 'resolvedUrl' => $base.'apilifecycle', 'title' => 'Lifecycle', 'suggested' => 'imported'],
			],
		]);
	}//end donApi()

	/**
	 * The service over a fake importer and a recording writer.
	 *
	 * @param \Throwable|null $refusal What the writer throws, or null to accept.
	 *
	 * @return ProviderSchemaImport The subject.
	 */
	private function subject(?\Throwable $refusal = null): ProviderSchemaImport {
		$imports = $this->createMock(ProviderImportService::class);
		$imports->method('preview')->willReturn($this->reported ?? $this->donApi());

		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(false);
		$writer->method('write')->willReturnCallback(
			function (array $schema) use ($refusal): array {
				if ($refusal !== null) {
					throw $refusal;
				}

				$this->written[] = $schema;
				return ['id' => 1, 'uuid' => 'u', 'slug' => $schema['slug'], 'register' => null];
			}
		);

		return new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer, referenced: $this->referenced());
	}//end subject()

	/**
	 * A schema that extends a remote parent: its own property, the two it inherited, and the allOf reference.
	 *
	 * @return ImportedSchema The imported schema.
	 */
	private function badRequest(): ImportedSchema {
		$base = 'https://static.developer.overheid.nl/schemas/don/';
		return new ImportedSchema([
			'heading' => new ImportedSchemaHeading(title: 'Bad request', description: ''),
			'definition' => new ImportedSchemaDefinition(
				properties: ['invalidParams' => ['type' => 'string'], 'type' => ['type' => 'string'], 'title' => ['type' => 'string']],
				jsonld: []
			),
			'importSource' => ['upstream' => ['url' => $base.'bad-request', 'iri' => $base.'bad-request', 'commit' => '9b2c4e1']],
			'references' => [
				['kind' => 'allOf', 'property' => 'allOf:Problem', 'ref' => 'problem', 'resolvedUrl' => $base.'problem', 'title' => 'Problem', 'array' => false, 'suggested' => 'imported', 'inherited' => ['type', 'title']],
			],
		]);
	}//end badRequest()

	/**
	 * Scenario "An allOf parent is linked": the parent is created first, the root sets allOf to it and no longer repeats the inherited properties.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testALinkedAllOfParentIsImportedAndTheRootExtendsIt(): void {
		$this->reported = $this->badRequest();
		$this->documents['https://static.developer.overheid.nl/schemas/don/problem'] = ['title' => 'Problem', 'properties' => ['type' => ['type' => 'string'], 'title' => ['type' => 'string']]];
		$result = $this->subject()->import(request: $this->request(plan: ['allOf:Problem' => ['mode' => 'imported']]), userId: 'sanne');

		$this->assertSame(['don-problem', 'don-bad-request'], array_column($result->created, 'slug'));
		[$parent, $root] = $this->written;
		$this->assertSame(['type', 'title'], array_keys($parent['properties']));
		$this->assertSame(['don-problem'], $root['allOf']);
		$this->assertSame(['invalidParams'], array_keys($root['properties']));
	}//end testALinkedAllOfParentIsImportedAndTheRootExtendsIt()

	/**
	 * Scenario "An allOf parent is inlined": nothing is fetched, the root keeps the merged properties and has no allOf.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testAnInlinedAllOfParentStaysMergedAndIsNotLinked(): void {
		$this->reported = $this->badRequest();
		$result = $this->subject()->import(request: $this->request(plan: ['allOf:Problem' => ['mode' => 'inline']]), userId: 'sanne');

		$this->assertSame(['don-bad-request'], array_column($result->created, 'slug'));
		$this->assertArrayNotHasKey('allOf', $this->written[0]);
		$this->assertSame(['invalidParams', 'type', 'title'], array_keys($this->written[0]['properties']));
		$this->assertSame([], $this->fetched);
	}//end testAnInlinedAllOfParentStaysMergedAndIsNotLinked()

	/**
	 * A request for the DON api schema with a reference plan.
	 *
	 * @param array<string, mixed> $plan The reference plan.
	 *
	 * @return ProviderImportRequest The request.
	 */
	private function request(array $plan): ProviderImportRequest {
		$don = (new SchemaProviderPresets())->get('don');
		$source = new SourceReference(provider: $don, reference: 'api');
		return new ProviderImportRequest(source: $source, options: ImportOptions::fromArray(payload: ['referencePlan' => $plan]));
	}//end request()

	/**
	 * Scenario "An undecided reference blocks the import": 409 and no schema created.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testAnUndecidedReferenceBlocksTheImport(): void {
		try {
			$this->subject()->import(request: $this->request(plan: ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation']]), userId: 'sanne');
			$this->fail('Expected reference_plan_required');
		} catch (SchemaFetchException $e) {
			$this->assertSame('reference_plan_required', $e->errorCode);
			$this->assertSame(409, $e->httpStatus);
			$this->assertSame(['lifecycle'], array_column($e->detail['references'], 'property'));
		}

		$this->assertSame([], $this->written);
	}//end testAnUndecidedReferenceBlocksTheImport()

	/**
	 * Scenario "A reference to an already imported schema is bound": a relation property after import.
	 * The imported reference is fetched and created in the same batch, before the root, and the root
	 * refers to it by its prefixed slug; the batch answers 200.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testBoundReferenceBecomesARelationAndAnImportedOneIsCreatedInTheBatch(): void {
		$plan   = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'imported']];
		$result = $this->subject()->import(request: $this->request(plan: $plan), userId: 'sanne');

		$this->assertSame(200, $result->httpStatus());
		$this->assertSame(2, $result->requested);
		$this->assertSame(['don-lifecycle', 'don-api'], array_column($result->created, 'slug'));
		$this->assertSame([], $result->skipped);
		$this->assertSame(['https://static.developer.overheid.nl/schemas/don/apilifecycle'], $this->fetched);

		[$lifecycle, $api] = $this->written;
		$this->assertSame('don-organisation', $api['properties']['organisation']['$ref']);
		$this->assertSame('related-object', $api['properties']['organisation']['objectConfiguration']['handling']);
		$this->assertSame('don-lifecycle', $api['properties']['lifecycle']['$ref']);
		$this->assertSame('Lifecycle', $lifecycle['title']);
		$this->assertSame(['status'], $lifecycle['required']);
		$this->assertSame('https://static.developer.overheid.nl/schemas/don/apilifecycle', $lifecycle['source']);
		$this->assertSame('don', $lifecycle['configuration']['importSource']['provider']);
		$this->assertSame('sanne', $lifecycle['configuration']['importSource']['importedBy']);
		$this->assertSame('9b2c4e1', $lifecycle['configuration']['importSource']['upstream']['commit']);
	}//end testBoundReferenceBecomesARelationAndAnImportedOneIsCreatedInTheBatch()

	/**
	 * Scenario "A cycle imports each schema once": a referenced document that refers back to the root
	 * binds to the root's slug instead of importing the root a second time.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testAReferenceBackToTheRootBindsToTheRoot(): void {
		$this->documents['https://static.developer.overheid.nl/schemas/don/apilifecycle']['properties']['api'] = ['$ref' => 'api'];
		$plan   = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'imported']];
		$result = $this->subject()->import(request: $this->request(plan: $plan), userId: 'sanne');

		$this->assertSame(['don-lifecycle', 'don-api'], array_column($result->created, 'slug'));
		$this->assertSame('don-api', $this->written[0]['properties']['api']['$ref']);
		$this->assertSame(['https://static.developer.overheid.nl/schemas/don/apilifecycle'], $this->fetched);
	}//end testAReferenceBackToTheRootBindsToTheRoot()

	/**
	 * A reference the importer reported without a document URL cannot be fetched: it is listed as
	 * skipped with the reason, and the batch answers 207.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function testAReferenceWithoutADocumentUrlIsSkipped(): void {
		$imports = $this->createMock(ProviderImportService::class);
		$record  = $this->donApi();
		$imports->method('preview')->willReturn(new ImportedSchema([
			'heading' => new ImportedSchemaHeading(title: 'Api', description: 'An API.'),
			'definition' => new ImportedSchemaDefinition(properties: ['name' => ['type' => 'string']], jsonld: []),
			'importSource' => $record->importSource,
			'references' => [['property' => 'lifecycle', 'ref' => 'Lifecycle', 'title' => 'Lifecycle', 'suggested' => 'imported']],
		]));
		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(false);
		$writer->method('write')->willReturnCallback(static fn (array $schema): array => ['id' => 1, 'uuid' => 'u', 'slug' => $schema['slug'], 'register' => null]);
		$subject = new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer, referenced: $this->referenced());

		$result = $subject->import(request: $this->request(plan: ['lifecycle' => ['mode' => 'imported']]), userId: 'sanne');

		$this->assertSame(207, $result->httpStatus());
		$this->assertSame(2, $result->requested);
		$this->assertSame('Lifecycle', $result->skipped[0]['reference']);
		$this->assertSame(ReferencePlacement::NOT_IN_BATCH, $result->skipped[0]['reason']);
		$this->assertSame([], $this->fetched);
	}//end testAReferenceWithoutADocumentUrlIsSkipped()

	/**
	 * Scenario "Provenance recorded on import": provider, upstream, importedBy, plan; source is upstream.url.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#requirement-imported-schemas-must-record-provenance-and-support-guarded-update-from-source
	 */
	public function testProvenanceIsRecordedOnImport(): void {
		$plan = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'inline']];
		$this->subject()->import(request: $this->request(plan: $plan), userId: 'sanne');
		$schema = $this->written[0];
		$block  = $schema['configuration']['importSource'];

		$this->assertSame('https://static.developer.overheid.nl/schemas/don/api', $schema['source']);
		$this->assertSame('don', $block['provider']);
		$this->assertSame('api', $block['reference']);
		$this->assertSame('9b2c4e1', $block['upstream']['commit']);
		$this->assertSame('https://schemas.developer.overheid.nl/schemas/don/api', $block['upstream']['iri']);
		$this->assertSame('sanne', $block['importedBy']);
		$this->assertSame($plan, $block['references']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $block['importedAt']);
	}//end testProvenanceIsRecordedOnImport()

	/**
	 * The markers an importer sets (here `x-rdf-class`) reach the stored schema beside the provenance block,
	 * and they cannot replace the provenance or the JSON-LD context.
	 *
	 * @return void
	 */
	public function testImporterMarkersReachTheStoredSchemaBesideTheProvenance(): void {
		$imports = $this->createMock(ProviderImportService::class);
		$imports->method('preview')->willReturn(new ImportedSchema([
			'heading' => new ImportedSchemaHeading(title: 'Boom', description: 'A tree.'),
			'definition' => new ImportedSchemaDefinition(
				properties: ['name' => ['type' => 'string']],
				jsonld: ['@vocab' => 'https://example.test/', 'type' => 'https://example.test/Boom', 'properties' => ['name' => 'https://example.test/name']]
			),
			'importSource' => ['upstream' => ['url' => 'https://example.test/trees.ttl']],
			'configuration' => [
				'x-rdf-class' => 'https://example.test/Boom',
				'jsonld' => 'overwritten',
				'importSource' => 'overwritten',
			],
		]));
		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(false);
		$writer->method('write')->willReturnCallback(
			function (array $schema): array {
				$this->written[] = $schema;
				return ['id' => 1, 'uuid' => 'u', 'slug' => $schema['slug'], 'register' => null];
			}
		);
		$subject = new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer, referenced: $this->referenced());

		$subject->import(request: $this->request(plan: []), userId: 'sanne');
		$configuration = $this->written[0]['configuration'];

		$this->assertSame('https://example.test/Boom', $configuration['x-rdf-class']);
		$this->assertSame('https://example.test/', $configuration['jsonld']['@vocab']);
		$this->assertIsArray($configuration['importSource']);
		$this->assertSame('sanne', $configuration['importSource']['importedBy']);
	}//end testImporterMarkersReachTheStoredSchemaBesideTheProvenance()

	/**
	 * Scenario "A batch reports what it dropped": a refused schema is dropped with the reason, 422.
	 *
	 * @return void
	 */
	public function testARefusedSchemaIsDropped(): void {
		$plan   = ['organisation' => ['mode' => 'bound', 'schema' => 'x'], 'lifecycle' => ['mode' => 'bound', 'schema' => 'y']];
		$result = $this->subject(refusal: new \Exception('properties.name: invalid'))->import(request: $this->request(plan: $plan), userId: 'sanne');

		$this->assertSame(422, $result->httpStatus());
		$this->assertSame([['reference' => 'api', 'reason' => 'properties.name: invalid']], $result->dropped);
		$this->assertSame([], $result->created);
	}//end testARefusedSchemaIsDropped()

	/**
	 * A taken slug is refused with 409 slug_collision before any write.
	 *
	 * @return void
	 */
	public function testATakenSlugIsRefused(): void {
		$imports = $this->createMock(ProviderImportService::class);
		$imports->method('preview')->willReturn($this->donApi());
		$writer = $this->createMock(ImportedSchemaWriter::class);
		$writer->method('slugTaken')->willReturn(true);
		$writer->expects($this->never())->method('write');
		$subject = new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer, referenced: $this->referenced());

		$this->expectException(SchemaFetchException::class);
		$this->expectExceptionMessage('A schema with this slug exists.');
		$subject->import(request: $this->request(plan: ['organisation' => ['mode' => 'inline'], 'lifecycle' => ['mode' => 'inline']]), userId: 'sanne');
	}//end testATakenSlugIsRefused()

}//end class
