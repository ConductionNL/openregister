<?php

/**
 * OpenRegister Schema Import — ReferencedSchemas.
 *
 * Decides the references of an import's root schema as one batch. A
 * reference the importer resolved to a document URL goes through the
 * reference batch: bound becomes a relation, inline nests the referenced
 * properties, imported adds the referenced document as its own schema
 * (recursively, depth capped, a cycle closed by binding). A reference
 * without a document URL keeps the placement rules: bound becomes a
 * relation, anything else is listed as skipped.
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

use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRequest;
use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRun;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferenceBatch;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;

/**
 * The referenced schemas of one import, planned before anything is written.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class ReferencedSchemas {
	/**
	 * Constructor.
	 *
	 * @param ReferenceBatch    $batch The recursive reference batch.
	 * @param BoundSchemaLookup $bound The lookup that suggests binding to a schema imported before.
	 */
	public function __construct(
		private readonly ReferenceBatch $batch,
		private readonly BoundSchemaLookup $bound,
	) {
	}//end __construct()

	/**
	 * Plan the references of a root schema.
	 *
	 * @param ProviderImportRequest $request The provider reference and the options with the decided plan.
	 * @param array<string, mixed>  $draft   The root's guarded draft: references, slug and upstream.
	 *
	 * @return array<string, array<mixed>> properties (the root's reference properties), schemas (the referenced
	 *         schemas to create, deepest first, each guarded), skipped (the references left out) and warnings.
	 *
	 * @throws \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException When a referenced document cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function plan(ProviderImportRequest $request, array $draft): array {
		[$located, $other] = self::partition(references: (array) $draft['references']);
		$placed = (new ReferencePlacement())->place(references: $other, plan: $this->decided(request: $request));
		if ($located === []) {
			return $placed + ['schemas' => [], 'warnings' => [], 'allOf' => [], 'inherited' => []];
		}

		$run = $this->batch->around(references: $located, run: $this->run(request: $request, draft: $draft));
		return $this->planned(run: $run, placed: $placed);
	}//end plan()

	/**
	 * The plan the batch run and the placed references add up to.
	 *
	 * @param BatchRun             $run    The finished batch run.
	 * @param array<string, mixed> $placed The placed relation properties and skipped references.
	 *
	 * @return array<string, array<mixed>> properties, schemas, skipped, warnings, allOf and inherited.
	 */
	private function planned(BatchRun $run, array $placed): array {
		$counts = ['allOf' => $run->parents, 'inherited' => $run->inherited, 'warnings' => $run->warnings];
		return $counts + [
			'properties' => array_merge($placed['properties'], $run->root),
			'schemas' => $this->guarded(schemas: $run->schemas),
			'skipped' => $placed['skipped'],
		];
	}//end planned()

	/**
	 * The decided reference plan of the request.
	 *
	 * @param ProviderImportRequest $request The provider reference and the options.
	 *
	 * @return ReferencePlan The plan.
	 */
	private function decided(ProviderImportRequest $request): ReferencePlan {
		return new ReferencePlan(plan: $request->options->referencePlan);
	}//end decided()

	/**
	 * A new batch run in which a reference back to the root binds to the root's slug.
	 *
	 * @param ProviderImportRequest $request The provider reference and the options.
	 * @param array<string, mixed>  $draft   The root's draft: slug and upstream.
	 *
	 * @return BatchRun The run.
	 */
	private function run(ProviderImportRequest $request, array $draft): BatchRun {
		$context = new RefContext(provider: $request->source->provider, bound: $this->bound);
		$run     = new BatchRun(request: new BatchRequest(context: $context, plan: $this->decided(request: $request)));
		$run->visited[(string) ($draft['upstream']['url'] ?? '')] = (string) $draft['slug'];
		return $run;
	}//end run()

	/**
	 * Split the references into those with a document URL the batch can fetch and the others.
	 *
	 * @param array<int, array<string, mixed>> $references The root's references.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} Located, then the others.
	 */
	private static function partition(array $references): array {
		$located = array_values(array_filter($references, static fn (array $reference): bool => self::located(reference: $reference)));
		$other   = array_values(array_filter($references, static fn (array $reference): bool => self::located(reference: $reference) === false));
		return [$located, $other];
	}//end partition()

	/**
	 * Whether the importer resolved a reference to a document URL the batch can fetch.
	 *
	 * @param array<string, mixed> $reference The reference.
	 *
	 * @return bool True with a non-empty resolvedUrl.
	 */
	private static function located(array $reference): bool {
		return is_string($reference['resolvedUrl'] ?? null) === true && $reference['resolvedUrl'] !== '';
	}//end located()

	/**
	 * The referenced schemas through the mapper's guard rails, deepest first.
	 *
	 * @param array<int, array<string, mixed>> $schemas The batch's schemas: url, slug, depth, title, required, properties.
	 *
	 * @return array<int, array<string, mixed>> url, slug, depth, title, properties, required, warnings.
	 */
	private function guarded(array $schemas): array {
		usort($schemas, static fn (array $one, array $two): int => ($two['depth'] <=> $one['depth']));
		return array_map(fn (array $schema): array => $this->guardedOne(schema: $schema), $schemas);
	}//end guarded()

	/**
	 * One referenced schema through the mapper's guard rails.
	 *
	 * @param array<string, mixed> $schema The batch schema: url, slug, depth, title, required, properties.
	 *
	 * @return array<string, mixed> url, slug, depth, title, properties, required, warnings.
	 */
	private function guardedOne(array $schema): array {
		$properties = (array) $schema['properties'];
		$mapper     = new OpenRegisterMapper();
		$required   = array_merge((array) ($schema['required'] ?? []), $mapper->requiredNames(properties: $properties));
		$checked    = $mapper->guard(properties: $properties, required: array_values(array_unique($required)));
		return [
			'url' => (string) $schema['url'],
			'slug' => (string) $schema['slug'],
			'depth' => (int) $schema['depth'],
			'title' => self::titleOf(schema: $schema),
			'properties' => $checked->properties,
			'required' => $checked->required,
			'warnings' => $checked->warnings,
		];
	}//end guardedOne()

	/**
	 * A referenced schema's title: the reference's title, else the last segment of its URL.
	 *
	 * @param array<string, mixed> $schema The batch schema.
	 *
	 * @return string The title.
	 */
	private static function titleOf(array $schema): string {
		$title = (string) ($schema['title'] ?? '');
		if ($title !== '') {
			return $title;
		}

		return basename((string) parse_url((string) $schema['url'], PHP_URL_PATH));
	}//end titleOf()
}//end class
