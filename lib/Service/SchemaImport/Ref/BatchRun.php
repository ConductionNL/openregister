<?php

/**
 * OpenRegister Schema Import — one run of a reference batch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

/**
 * The queue of documents still to resolve, the URLs already in the batch with their slugs, and the
 * schemas and warnings collected.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class BatchRun {

	/**
	 * The deepest level a referenced schema is imported at.
	 *
	 * @var integer
	 */
	public const MAX_DEPTH = 5;

	/**
	 * Resolved URL (without fragment-less duplicates) to the slug it is imported as.
	 *
	 * @var array<string, string>
	 */
	public array $visited = [];

	/**
	 * Documents still to resolve: document (null until fetched), depth, url, slug.
	 *
	 * @var array<int, array{document: RefDocument|null, depth: int, url: string, slug: string, title?: string}>
	 */
	public array $queue = [];

	/**
	 * The schemas of the batch: url, slug, depth, title, required (the document's own list), properties, references.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $schemas = [];

	/**
	 * The warnings with the URL of the schema they concern.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $warnings = [];

	/**
	 * The root's own reference properties, decided in the batch: property name to definition.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $root = [];

	/**
	 * The schemas the root extends (its allOf): slugs of imported or bound parents.
	 *
	 * @var array<int, string>
	 */
	public array $parents = [];

	/**
	 * The property names the root inherits from a linked parent, so it does not repeat them.
	 *
	 * @var array<int, string>
	 */
	public array $inherited = [];

	/**
	 * Constructor.
	 *
	 * @param BatchRequest $request The request.
	 */
	public function __construct(
		public readonly BatchRequest $request
	) {
	}//end __construct()

	/**
	 * Put a document in the batch under a slug, unless its URL is already there.
	 *
	 * @param array{document: RefDocument|null, depth: int, url: string, slug: string, title?: string} $item The document.
	 *
	 * @return string The slug the URL is imported as.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function enqueue(array $item): string {
		if (isset($this->visited[$item['url']]) === false) {
			$this->visited[$item['url']] = $item['slug'];
			$this->queue[] = $item;
		}

		return $this->visited[$item['url']];
	}//end enqueue()

	/**
	 * Record a resolved document of the batch and its warnings.
	 *
	 * @param array{document: RefDocument|null, depth: int, url: string, slug: string, title?: string} $item       The document.
	 * @param RefResolution                                                             $resolution Its decided properties, references and warnings.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function record(array $item, RefResolution $resolution): void {
		$schema  = ['url' => $item['url'], 'slug' => $item['slug'], 'depth' => $item['depth']];
		$schema += ['title' => (string) ($item['title'] ?? ''), 'required' => (array) ($item['required'] ?? [])];
		$this->schemas[] = $schema + ['properties' => $resolution->properties, 'references' => $resolution->references];
		foreach ($resolution->warnings as $warning) {
			$this->warnings[] = ['url' => $item['url']] + $warning;
		}
	}//end record()

}//end class
