<?php

/**
 * OpenRegister Schema Import — ProviderSchemaImport.
 *
 * Imports one reference of a provider as a local schema: maps it through
 * the guard rails (the same draft the preview shows), refuses while a
 * reference is undecided (409 reference_plan_required) or the slug is taken
 * (409 slug_collision), turns bound references into relation properties,
 * writes the provenance block and creates the schema through the canonical
 * create path. Nothing is written before every refusal has been checked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use DateTimeImmutable;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;

/**
 * The import of one provider reference, answered as a batch result.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ProviderSchemaImport {
	/**
	 * Constructor.
	 *
	 * @param ProviderPreview      $preview    The guarded draft of the reference (the preview route reads it too).
	 * @param ImportedSchemaWriter $writer     The schema create path and slug lookup.
	 * @param ReferencedSchemas    $referenced The batch of the root's references.
	 */
	public function __construct(
		private readonly ProviderPreview $preview,
		private readonly ImportedSchemaWriter $writer,
		private readonly ReferencedSchemas $referenced,
	) {
	}//end __construct()

	/**
	 * The preview this import drafts with, for the preview route.
	 *
	 * @return ProviderPreview The preview.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function previewer(): ProviderPreview {
		return $this->preview;
	}//end previewer()

	/**
	 * Import one reference of a provider.
	 *
	 * @param ProviderImportRequest $request The provider reference and the options.
	 * @param string                $userId  The Nextcloud user id recorded as importedBy.
	 *
	 * @return ImportBatchResult requested, created, skipped and dropped (200, 207 or 422).
	 *
	 * @throws SchemaFetchException 409 reference_plan_required or slug_collision; a fetch failure with its own code.
	 * @throws \OCA\OpenRegister\Exception\SchemaImportException When no importer reads the provider or the reference is unknown.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function import(ProviderImportRequest $request, string $userId): ImportBatchResult {
		$draft = $this->preview->draft(source: $request->source, options: $request->options);
		$plan  = new ReferencePlan(plan: $request->options->referencePlan);
		$plan->assertDecided(references: $draft['references']);
		$placed = $this->referenced->plan(request: $request, draft: $draft);
		foreach (array_merge([$draft], $placed['schemas']) as $schema) {
			$this->assertSlugFree(slug: (string) $schema['slug']);
		}

		$draft['properties'] = array_merge(array_diff_key($draft['properties'], array_flip($placed['inherited'])), $placed['properties']);
		$draft['allOf']      = $placed['allOf'];
		$draft['skipped']    = $placed['skipped'];
		$draft['referenced'] = $placed['schemas'];
		$draft['importedBy'] = $userId;

		return $this->persist(draft: $draft, request: $request);
	}//end import()

	/**
	 * Create the referenced schemas, deepest first, then the root, and answer the batch result;
	 * a refused schema is listed as dropped and the others are still created.
	 *
	 * @param array<string, mixed>  $draft   The guarded draft with the placed relations, skipped references,
	 *                                       the referenced schemas and importedBy.
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return ImportBatchResult The result of this batch.
	 */
	private function persist(array $draft, ProviderImportRequest $request): ImportBatchResult {
		$result = ['requested' => (1 + count($draft['referenced']) + count($draft['skipped'])), 'skipped' => $draft['skipped']];
		$result += ['created' => [], 'dropped' => []];
		foreach ($this->writes(draft: $draft, request: $request) as $write) {
			try {
				$created = $this->writer->write(schema: $write['schema'], registerId: $request->options->targetRegister);
			} catch (\Exception $e) {
				$result['dropped'][] = ['reference' => $write['reference'], 'reason' => $e->getMessage()];
				continue;
			}

			$result['created'][] = ['reference' => $write['reference']] + $created;
		}

		return new ImportBatchResult(record: $result);
	}//end persist()

	/**
	 * The schema arrays to create, in order: the referenced schemas deepest first, then the root.
	 *
	 * @param array<string, mixed>  $draft   The guarded draft with the referenced schemas and importedBy.
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return array<int, array{reference: string, schema: array<string, mixed>}> The writes.
	 */
	private function writes(array $draft, ProviderImportRequest $request): array {
		$writes = [];
		foreach ($draft['referenced'] as $schema) {
			$schema  += ['rootUpstream' => (array) $draft['upstream'], 'importedBy' => $draft['importedBy']];
			$writes[] = ['reference' => (string) $schema['url'], 'schema' => $this->referencedArray(schema: $schema, request: $request)];
		}

		$writes[] = ['reference' => $request->source->reference, 'schema' => $this->schemaArray(draft: $draft, request: $request)];
		return $writes;
	}//end writes()

	/**
	 * The schema array of a referenced schema: its guarded properties and its own provenance block.
	 *
	 * @param array<string, mixed>  $schema  The referenced schema: url, slug, title, properties, required,
	 *                                       and the root's upstream block and importedBy.
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return array<string, mixed> title, slug, properties, required, configuration and source.
	 */
	private function referencedArray(array $schema, ProviderImportRequest $request): array {
		$upstream = ['url' => (string) $schema['url']] + array_diff_key($schema['rootUpstream'], array_flip(['url', 'iri', 'etag']));
		$facts    = [
			'reference' => (string) $schema['url'],
			'upstream' => $upstream,
			'importedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			'importedBy' => $schema['importedBy'],
			'baseline' => $schema['properties'],
		];
		$provenance   = new ProvenanceBlock();
		$importSource = $provenance->build(provider: $request->source->provider, facts: $facts);
		$created      = array_intersect_key($schema, array_flip(['title', 'slug', 'properties', 'required']));
		$created['configuration'] = ['importSource' => $importSource];

		return $created + array_filter(['source' => $provenance->sourceUrl(importSource: $importSource)]);
	}//end referencedArray()

	/**
	 * Refuse a slug that an existing schema holds.
	 *
	 * @param string $slug The proposed or chosen slug.
	 *
	 * @return void
	 *
	 * @throws SchemaFetchException slug_collision (409) naming the slug.
	 */
	private function assertSlugFree(string $slug): void {
		if ($this->writer->slugTaken(slug: $slug) === false) {
			return;
		}

		throw new SchemaFetchException(record: [
			'errorCode' => 'slug_collision',
			'httpStatus' => 409,
			'message' => 'A schema with this slug exists. Choose another slug, or update the existing schema from its source.',
			'detail' => ['slug' => $slug],
		]);
	}//end assertSlugFree()

	/**
	 * The schema array the create path stores: the guarded draft plus the provenance block.
	 *
	 * @param array<string, mixed>  $draft   The guarded draft with the placed relations and importedBy.
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return array<string, mixed> title, description, slug, properties, required, configuration and source.
	 */
	private function schemaArray(array $draft, ProviderImportRequest $request): array {
		$provenance   = new ProvenanceBlock();
		$importSource = $provenance->build(provider: $request->source->provider, facts: $this->facts(draft: $draft, request: $request));
		$schema       = array_intersect_key($draft, array_flip(['title', 'description', 'slug', 'properties', 'required']));
		$schema      += array_filter(['allOf' => (array) ($draft['allOf'] ?? [])]);
		$markers      = (array) ($draft['configuration'] ?? []);
		$schema['configuration'] = array_filter(['jsonld' => $draft['jsonld']]) + ['importSource' => $importSource] + $markers;

		return $schema + array_filter(['source' => $provenance->sourceUrl(importSource: $importSource)]);
	}//end schemaArray()

	/**
	 * The provenance facts of this import.
	 *
	 * @param array<string, mixed>  $draft   The guarded draft with importedBy.
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return array<string, mixed> reference, upstream, importedAt, importedBy, include, references, baseline.
	 */
	private function facts(array $draft, ProviderImportRequest $request): array {
		return [
			'reference' => $request->source->reference,
			'upstream' => $draft['upstream'],
			'importedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			'importedBy' => $draft['importedBy'],
			'include' => $request->options->include,
			'references' => $request->options->referencePlan,
			'baseline' => $draft['properties'],
		];
	}//end facts()
}//end class
