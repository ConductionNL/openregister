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
use OCA\OpenRegister\Service\SchemaImport\ReferencePlacement;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use PHPUnit\Framework\TestCase;

/**
 * Import: the reference plan is checked before anything is written, bound references become
 * relations, references not in the batch are reported as skipped, a refused schema is dropped,
 * and the provenance block records the upstream URL as the schema's source.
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
		$imports->method('preview')->willReturn($this->donApi());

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

		return new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer);
	}//end subject()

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
	 * Scenario "A reference to an already imported schema is bound": a relation property after import;
	 * the imported reference is reported as skipped, so the batch answers 207.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function testBoundReferenceBecomesARelationAndAnImportedOneIsSkipped(): void {
		$plan   = ['organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'], 'lifecycle' => ['mode' => 'imported']];
		$result = $this->subject()->import(request: $this->request(plan: $plan), userId: 'sanne');
		$schema = $this->written[0];

		$this->assertSame(207, $result->httpStatus());
		$this->assertSame(2, $result->requested);
		$this->assertSame('don-api', $result->created[0]['slug']);
		$this->assertSame('https://static.developer.overheid.nl/schemas/don/apilifecycle', $result->skipped[0]['reference']);
		$this->assertSame(ReferencePlacement::NOT_IN_BATCH, $result->skipped[0]['reason']);
		$this->assertSame('don-organisation', $schema['properties']['organisation']['$ref']);
		$this->assertSame('related-object', $schema['properties']['organisation']['objectConfiguration']['handling']);
	}//end testBoundReferenceBecomesARelationAndAnImportedOneIsSkipped()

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
		$subject = new ProviderSchemaImport(preview: new ProviderPreview(imports: $imports, mapper: new OpenRegisterMapper()), writer: $writer);

		$this->expectException(SchemaFetchException::class);
		$this->expectExceptionMessage('A schema with this slug exists.');
		$subject->import(request: $this->request(plan: ['organisation' => ['mode' => 'inline'], 'lifecycle' => ['mode' => 'inline']]), userId: 'sanne');
	}//end testATakenSlugIsRefused()

}//end class
