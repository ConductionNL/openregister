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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BatchRequest;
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
	 * @param SchemaProvider                   $provider   The provider the root came from.
	 * @param array<int, array<string, mixed>> $references The root's references as the importer reported them.
	 * @param ReferencePlan                    $plan       The decided plan.
	 * @param array{url: string, slug: string}  $root       The root's upstream URL and slug.
	 *
	 * @return array<string, array<mixed>> properties (the root's reference properties), schemas, skipped and warnings:
	 *         the root's reference properties, the referenced schemas to create (deepest first, each guarded),
	 *         the references left out and the batch warnings.
	 *
	 * @throws \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException When a referenced document cannot be fetched.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function plan(SchemaProvider $provider, array $references, ReferencePlan $plan, array $root): array {
		$located = array_values(array_filter($references, static fn (array $reference): bool => self::located(reference: $reference)));
		$other   = array_values(array_filter($references, static fn (array $reference): bool => self::located(reference: $reference) === false));
		$placed  = (new ReferencePlacement())->place(references: $other, plan: $plan);
		if ($located === []) {
			return $placed + ['schemas' => [], 'warnings' => []];
		}

		$request = new BatchRequest(context: new RefContext(provider: $provider, bound: $this->bound), plan: $plan);
		$run     = $this->batch->around(references: $located, root: $root, request: $request);

		return [
			'properties' => array_merge($placed['properties'], $run->root),
			'schemas' => $this->guarded(schemas: $run->schemas),
			'skipped' => $placed['skipped'],
			'warnings' => $run->warnings,
		];
	}//end plan()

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
		$mapper  = new OpenRegisterMapper();
		$guarded = [];
		foreach ($schemas as $schema) {
			$properties = (array) $schema['properties'];
			$required   = array_values(array_unique(array_merge((array) ($schema['required'] ?? []), self::requiredOf(properties: $properties))));
			$checked    = $mapper->guard(properties: $properties, required: $required);
			$guarded[]  = [
				'url' => (string) $schema['url'],
				'slug' => (string) $schema['slug'],
				'depth' => (int) $schema['depth'],
				'title' => self::titleOf(schema: $schema),
				'properties' => $checked->properties,
				'required' => $checked->required,
				'warnings' => $checked->warnings,
			];
		}

		return $guarded;
	}//end guarded()

	/**
	 * The names of the properties marked required on the property itself.
	 *
	 * @param array<string, mixed> $properties The resolved properties.
	 *
	 * @return array<int, string> The required property names.
	 */
	private static function requiredOf(array $properties): array {
		$marked = array_filter(
			$properties,
			static fn (mixed $definition): bool => is_array($definition) === true && ($definition['required'] ?? false) === true
		);
		return array_map('strval', array_keys($marked));
	}//end requiredOf()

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

		$path = (string) parse_url((string) $schema['url'], PHP_URL_PATH);
		return basename($path);
	}//end titleOf()
}//end class
