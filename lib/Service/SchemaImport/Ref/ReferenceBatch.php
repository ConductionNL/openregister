<?php

/**
 * OpenRegister Schema Import — resolves a document and every schema it imports too, as one batch.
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

use OCA\OpenRegister\Service\SchemaImport\OpenRegisterMapper;

/**
 * Resolves the root, refuses while its plan leaves a reference undecided, and follows every
 * reference to import too (children follow their suggestion): a URL enters the batch once, a cycle
 * is closed by binding to the schema already in the batch, and the depth stops at five with a
 * warning. Bound and imported references become relation properties to the slug.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class ReferenceBatch {

	/**
	 * Constructor.
	 *
	 * @param RefResolver     $resolver The per-document resolver.
	 * @param ReferenceSource $source   Where referenced documents come from.
	 */
	public function __construct(
		private readonly RefResolver $resolver,
		private readonly ReferenceSource $source
	) {
	}//end __construct()

	/**
	 * Plan the documents an already imported root refers to.
	 *
	 * The root itself was read by its importer, so it is not fetched again: its references are
	 * decided here (plan first, then the suggestion), an imported one enters the batch at depth 1,
	 * and a reference back to the root binds to the root's slug.
	 *
	 * @param array<int, array<string, mixed>> $references The root's references, each with a resolvedUrl.
	 * @param BatchRun                         $run        A new run whose `visited` maps the root's URL to its slug.
	 *
	 * @return BatchRun The run: the root's reference properties in `root`, the referenced schemas in `schemas`.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function around(array $references, BatchRun $run): BatchRun {
		foreach ($references as $reference) {
			if (($reference['kind'] ?? '') === 'allOf') {
				$this->parent(reference: $reference + ['depth' => 0], run: $run);
				continue;
			}

			$run->root[(string) $reference['property']] = $this->decide(reference: $reference + ['depth' => 0], run: $run);
		}

		while ($run->queue !== []) {
			$this->resolveItem(item: array_shift($run->queue), run: $run);
		}

		return $run;
	}//end around()

	/**
	 * Plan the batch for a root document.
	 *
	 * @param RefDocument  $root    The root document.
	 * @param BatchRequest $request Context and the user's plan.
	 *
	 * @return BatchRun The schemas of the batch (url, slug, depth, properties, references) and the warnings.
	 *
	 * @throws \OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException reference_plan_required, or a fetch error.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function plan(RefDocument $root, BatchRequest $request): BatchRun {
		$run   = new BatchRun(request: $request);
		$title = (string) ($root->document['title'] ?? basename($root->fetchUrl));
		$run->enqueue(item: ['document' => $root, 'depth' => 0, 'url' => $root->fetchUrl, 'slug' => $this->slug(title: $title, run: $run)]);
		while ($run->queue !== []) {
			$this->resolveItem(item: array_shift($run->queue), run: $run);
		}

		return $run;
	}//end plan()

	/**
	 * Resolve one document of the batch and record it.
	 *
	 * @param array{document: RefDocument|null, depth: int, url: string, slug: string, title?: string} $item The document.
	 * @param BatchRun                                                                $run  The run.
	 *
	 * @return void
	 */
	private function resolveItem(array $item, BatchRun $run): void {
		$document   = $item['document'] ?? $this->source->document(provider: $run->request->context->provider, url: $item['url']);
		$resolution = $this->resolver->resolve(document: $document, context: $run->request->context);
		$item['required'] = array_values(array_map('strval', (array) ($document->document['required'] ?? [])));
		if ($item['depth'] === 0) {
			$run->request->plan->assertDecided(references: $resolution->references);
		}

		foreach ($resolution->references as $reference) {
			$resolution->properties[$reference['property']] = $this->decide(reference: $reference + ['depth' => $item['depth']], run: $run);
		}

		$run->record(item: $item, resolution: $resolution);
	}//end resolveItem()

	/**
	 * An allOf parent of the root under its decision: linked (imported too, or an existing schema) or merged inline.
	 *
	 * @param array<string, mixed> $reference The allOf reference-list entry with its depth.
	 * @param BatchRun             $run       The run.
	 *
	 * @return void
	 */
	private function parent(array $reference, BatchRun $run): void {
		$suggested = ['mode' => $reference['suggested'], 'schema' => ''];
		$decision  = $run->request->plan->decision(reference: $reference) ?? $suggested;
		if ($decision['mode'] === 'inline') {
			return;
		}

		$slug = (string) ($decision['schema'] ?? '');
		if ($decision['mode'] !== 'bound') {
			$title = (string) $reference['title'];
			$item  = ['document' => null, 'depth' => $reference['depth'] + 1, 'url' => (string) $reference['resolvedUrl']];
			$slug  = $run->enqueue(item: $item + ['slug' => $this->slug(title: $title, run: $run), 'title' => $title]);
		}

		$run->parents[]   = $slug;
		$run->inherited = array_merge($run->inherited, array_map('strval', (array) ($reference['inherited'] ?? [])));
	}//end parent()

	/**
	 * The property a reference becomes under its decision (the root's plan, else its suggestion).
	 *
	 * @param array<string, mixed> $reference The reference-list entry with the depth of its document.
	 * @param BatchRun             $run       The run.
	 *
	 * @return array<string, mixed> The property.
	 */
	private function decide(array $reference, BatchRun $run): array {
		$suggested = ['mode' => $reference['suggested'], 'schema' => (string) ($reference['boundTo'] ?? '')];
		$decision  = $run->request->plan->decision(reference: $reference) ?? $suggested;
		if ($decision['mode'] === 'bound') {
			return $run->request->plan->relation(reference: $reference, slug: $decision['schema']);
		}

		if ($decision['mode'] === 'inline') {
			return $this->inline(reference: $reference, run: $run);
		}

		return $this->imported(reference: $reference, run: $run);
	}//end decide()

	/**
	 * A reference imported too: a relation to the slug its URL has in the batch.
	 *
	 * @param array<string, mixed> $reference The reference-list entry with its depth.
	 * @param BatchRun             $run       The run.
	 *
	 * @return array<string, mixed> The relation property, or a string with x-source-ref past the depth cap.
	 */
	private function imported(array $reference, BatchRun $run): array {
		$url = (string) $reference['resolvedUrl'];
		if (isset($run->visited[$url]) === false && $reference['depth'] + 1 > BatchRun::MAX_DEPTH) {
			$run->warnings[] = ['code' => 'depth_cap', 'path' => 'properties.' . $reference['property'], 'ref' => $reference['ref'], 'resolvedUrl' => $url];
			return ['type' => 'string', 'title' => (string) $reference['title'], 'x-source-ref' => $reference['ref']];
		}

		$slug = $this->slug(title: (string) $reference['title'], run: $run);
		$item = ['document' => null, 'depth' => $reference['depth'] + 1, 'url' => $url, 'slug' => $slug, 'title' => (string) $reference['title']];
		$slug = $run->enqueue(item: $item);
		return $run->request->plan->relation(reference: $reference, slug: $slug);
	}//end imported()

	/**
	 * A reference inlined: the referenced document's resolved properties as a nested object.
	 *
	 * @param array<string, mixed> $reference The reference-list entry.
	 * @param BatchRun             $run       The run.
	 *
	 * @return array<string, mixed> The object property, or an array of it.
	 */
	private function inline(array $reference, BatchRun $run): array {
		$document = $this->source->document(provider: $run->request->context->provider, url: (string) $reference['resolvedUrl']);
		$resolved = $this->resolver->resolve(document: $document, context: $run->request->context);
		$object   = ['type' => 'object', 'title' => (string) $reference['title'], 'properties' => $resolved->properties];
		if (($reference['array'] ?? false) === true) {
			return ['type' => 'array', 'title' => $object['title'], 'items' => $object];
		}

		return $object;
	}//end inline()

	/**
	 * The slug proposed for a schema of the batch, with the provider's prefix.
	 *
	 * @param string   $title The schema title.
	 * @param BatchRun $run   The run.
	 *
	 * @return string The slug.
	 */
	private function slug(string $title, BatchRun $run): string {
		return (new OpenRegisterMapper())->proposeSlug(provider: $run->request->context->provider, title: $title);
	}//end slug()

}//end class
