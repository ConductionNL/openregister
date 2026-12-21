<?php

/**
 * SchemaSlugRename — the `renameSchema` migration operation.
 *
 * Renames a schema's slug as one recorded migration run: the old slug joins the
 * schema's `formerSlugs`, and every `$ref` and `items.$ref` in other schemas
 * that named the old slug is rewritten to the new one. Objects do not change:
 * they point at their schema by id. Rolling the run back restores the slug,
 * the former slugs and the rewritten references.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;

/**
 * Plans, runs and rolls back a schema slug rename.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaSlugRename {

	/**
	 * The op of a slug rename in a migration plan.
	 *
	 * @var string
	 */
	public const OP = 'renameSchema';

	/**
	 * The report key a slug rename run keeps what it changed under.
	 *
	 * @var string
	 */
	public const REPORT_KEY = 'renameSchema';

	/**
	 * The run ledger and the object population; object counts for the preview.
	 *
	 * @var SchemaPopulationRuns
	 */
	private readonly SchemaPopulationRuns $runs;

	/**
	 * Puts a slug rename run's slug and references back.
	 *
	 * @var SchemaSlugRollback
	 */
	private readonly SchemaSlugRollback $rollbacks;

	/**
	 * Constructor.
	 *
	 * @param SchemaPopulationRuns $runs The run ledger, the schema lookup and the object population.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function __construct(SchemaPopulationRuns $runs) {
		$this->runs      = $runs;
		$this->rollbacks = new SchemaSlugRollback(schemaMapper: $runs->schemaMapper);
	}//end __construct()

	/**
	 * Whether a plan asks for a slug rename. Delegates to {@see SchemaSlugRenamePlan::isSlugRename()}.
	 *
	 * @param array<int|string, mixed> $plan The transform chain.
	 *
	 * @return bool True when any step is a `renameSchema`.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function isSlugRename(array $plan): bool {
		return SchemaSlugRenamePlan::isSlugRename(plan: $plan);
	}//end isSlugRename()

	/**
	 * The problems with a slug rename plan; empty when it is valid. Delegates to {@see SchemaSlugRenamePlan::problems()}.
	 *
	 * @param array<int|string, mixed> $plan The transform chain.
	 *
	 * @return array<int, string> The problems.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function problems(array $plan): array {
		return SchemaSlugRenamePlan::problems(plan: $plan);
	}//end problems()

	/**
	 * What a slug rename would change, without changing it.
	 *
	 * @param MigrationRequest $request The schema, its register and the plan.
	 *
	 * @return array<string, mixed> The op, the slugs, the objects of the schema and the schemas whose references change.
	 *
	 * @throws InvalidArgumentException When the plan cannot run against this schema.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function preview(MigrationRequest $request): array {
		[$schema, $from, $to] = $this->checkedRename(request: $request);

		return [
			'op' => self::OP,
			'from' => $from,
			'to' => $to,
			'objects' => $this->countObjects(request: $request),
			'schemas' => self::previewedSchemas(rewrites: $this->referenceRewrites(schema: $schema, from: $from, to: $to)),
		];
	}//end preview()

	/**
	 * Each schema whose references a rename would rewrite, with the dotted paths of those references.
	 *
	 * @param array<int, array{schema: Schema, paths: array<int, array{path: array<int, string>}>}> $rewrites The rewrites.
	 *
	 * @return array<int, array{id: int|null, slug: string|null, paths: array<int, string>}> The schemas.
	 */
	private static function previewedSchemas(array $rewrites): array {
		$schemas = [];
		foreach ($rewrites as $rewrite) {
			$schemas[] = [
				'id' => $rewrite['schema']->getId(),
				'slug' => $rewrite['schema']->getSlug(),
				'paths' => array_map(static fn (array $change): string => implode('.', $change['path']), $rewrite['paths']),
			];
		}

		return $schemas;
	}//end previewedSchemas()

	/**
	 * Rename the slug and rewrite the references to it, recorded as a completed run.
	 *
	 * @param MigrationRequest $request   The schema, its register and the plan.
	 * @param string|null      $startedBy The user starting the rename.
	 *
	 * @return SchemaRun The completed run.
	 *
	 * @throws InvalidArgumentException When the plan cannot run against this schema.
	 * @throws SchemaRunConcurrencyException When another run on the schema is active.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function run(MigrationRequest $request, ?string $startedBy = null): SchemaRun {
		[$schema, $from, $to] = $this->checkedRename(request: $request);
		if ($this->runs->runMapper->findActiveForSchema($request->schemaId) !== null) {
			throw new SchemaRunConcurrencyException(message: 'An active run already exists for this schema.');
		}

		$refs         = $this->applyReferenceRewrites(rewrites: $this->referenceRewrites(schema: $schema, from: $from, to: $to));
		$formerBefore = $schema->getFormerSlugs();
		$schema->setSlug($to);
		$schema->setFormerSlugs(self::formerSlugsAfter(former: ($formerBefore ?? []), from: $from, to: $to));
		$this->runs->schemaMapper->update($schema);

		$report = ['from' => $from, 'to' => $to, 'formerSlugs' => $formerBefore, 'references' => $refs];
		return $this->completedRun(request: $request, fields: ['startedBy' => $startedBy, 'report' => [self::REPORT_KEY => $report]]);
	}//end run()

	/**
	 * Save each rewritten schema and list the references changed in it.
	 *
	 * @param array<int, array{schema: Schema, properties: array<int|string, mixed>, paths: array<int, mixed>}> $rewrites The rewrites.
	 *
	 * @return array<int, array{schemaId: int, paths: array<int, mixed>}> The schema id and changed paths of each.
	 */
	private function applyReferenceRewrites(array $rewrites): array {
		$refs = [];
		foreach ($rewrites as $rewrite) {
			$rewrite['schema']->setProperties($rewrite['properties']);
			$this->runs->schemaMapper->update($rewrite['schema']);
			$refs[] = ['schemaId' => (int)$rewrite['schema']->getId(), 'paths' => $rewrite['paths']];
		}

		return $refs;
	}//end applyReferenceRewrites()

	/**
	 * Record the rename as a completed migration run: the slug itself plus one step per rewritten schema.
	 *
	 * @param MigrationRequest     $request The schema, its register and the plan.
	 * @param array<string, mixed> $fields  The `startedBy` and the `report` (whose references are counted).
	 *
	 * @return SchemaRun The completed run.
	 */
	private function completedRun(MigrationRequest $request, array $fields): SchemaRun {
		$steps = 1 + count($fields['report'][self::REPORT_KEY]['references']);
		$run   = [
			'type' => SchemaRun::TYPE_MIGRATION,
			'state' => SchemaRun::STATE_COMPLETED,
			'total' => $steps,
			'processed' => $steps,
		];

		return $this->runs->runMapper->createFromArray(array_merge(self::requestFields(request: $request), $run, $fields));
	}//end completedRun()

	/**
	 * The fields a run takes from its request: the schema, the register, the plan and the options.
	 *
	 * @param MigrationRequest $request The request.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private static function requestFields(MigrationRequest $request): array {
		return [
			'schemaId' => $request->schemaId,
			'registerId' => $request->registerId,
			'plan' => $request->plan,
			'options' => $request->options,
		];
	}//end requestFields()

	/**
	 * Undo a slug rename run: the slug, the former slugs and every rewritten reference.
	 *
	 * A reference that no longer names the new slug was changed since the rename
	 * and is left as it is, counted as a conflict; so is the schema's slug.
	 *
	 * @param SchemaRun $run The slug rename run.
	 *
	 * @return array{restored: int, conflicts: int} What was restored and what was left.
	 *
	 * @throws InvalidArgumentException When the run is not a slug rename.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function rollback(SchemaRun $run): array {
		return $this->rollbacks->rollback(run: $run);
	}//end rollback()


	/**
	 * Rewrite the `$ref` and `items.$ref` of each property that names a slug.
	 *
	 * A reference names the slug bare (`melding`) or as the last segment of a
	 * path (`#/components/schemas/melding`). A reference by id or uuid does
	 * not change: the schema keeps both.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param string                   $from       The slug a reference names now.
	 * @param string                   $to         The slug it should name.
	 *
	 * @return array{0: array<int|string, mixed>, 1: array<int, array{path: array<int, string>, was: string, now: string}>}
	 *         The properties, and each reference rewritten with its value before and after.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function rewriteReferences(array $properties, string $from, string $to): array {
		$changes = [];
		$paths   = new SchemaPropertyPaths();
		foreach (self::referencePaths(properties: $properties) as $path) {
			$was = $paths->valueAt(properties: $properties, path: $path);
			$now = self::renamedReference(reference: $was, from: $from, to: $to);
			if ($now !== null) {
				$paths->setAt(properties: $properties, path: $path, value: $now);
				$changes[] = ['path' => $path, 'was' => (string)$was, 'now' => $now];
			}
		}

		return [$properties, $changes];
	}//end rewriteReferences()

	/**
	 * The paths where a property can hold a reference: its `$ref` and its `items.$ref`.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, array<int, string>> The paths, property by property.
	 */
	private static function referencePaths(array $properties): array {
		$paths = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === true) {
				$paths[] = [(string)$name, '$ref'];
				$paths[] = [(string)$name, 'items', '$ref'];
			}
		}

		return $paths;
	}//end referencePaths()

	/**
	 * A reference to the old slug rewritten to the new one; null when it does not name the old slug.
	 *
	 * @param mixed  $reference The `$ref` value.
	 * @param string $from      The old slug.
	 * @param string $to        The new slug.
	 *
	 * @return string|null The rewritten reference.
	 */
	private static function renamedReference(mixed $reference, string $from, string $to): ?string {
		if (is_string($reference) === false) {
			return null;
		}

		if ($reference === $from) {
			return $to;
		}

		if (str_ends_with($reference, '/' . $from) === true) {
			return substr($reference, 0, -strlen($from)) . $to;
		}

		return null;
	}//end renamedReference()

	/**
	 * The former slugs once `from` is renamed to `to`.
	 *
	 * `from` is added at the end; `to` leaves the list, because a current slug
	 * is never also a former one (renaming back to an earlier slug).
	 *
	 * @param array<int, mixed> $former The former slugs before.
	 * @param string            $from   The slug being left.
	 * @param string            $to     The new slug.
	 *
	 * @return array<int, string> The former slugs after.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public static function formerSlugsAfter(array $former, string $from, string $to): array {
		$after = [];
		foreach ($former as $slug) {
			if (is_string($slug) === true && $slug !== $from && $slug !== $to) {
				$after[] = $slug;
			}
		}

		$after[] = $from;

		return $after;
	}//end formerSlugsAfter()

	/**
	 * The schema and the two slugs of a rename that can run, or the refusal.
	 *
	 * @param MigrationRequest $request The request.
	 *
	 * @return array{0: Schema, 1: string, 2: string} The schema, the old slug and the new slug.
	 *
	 * @throws InvalidArgumentException When the plan is invalid, `from` is not the current slug or `to` is taken.
	 */
	private function checkedRename(MigrationRequest $request): array {
		[$from, $to] = self::plannedSlugs(plan: $request->plan);
		$schema      = $this->runs->schemaMapper->find($request->schemaId);
		if ($schema->getSlug() !== $from) {
			throw new InvalidArgumentException(sprintf('renameSchema: "%s" is not the current slug of this schema.', $from));
		}

		if ($this->runs->schemaMapper->countBySlug($to) > 0) {
			throw new InvalidArgumentException(sprintf('renameSchema: the slug "%s" is already taken.', $to));
		}

		return [$schema, $from, $to];
	}//end checkedRename()

	/**
	 * The old and the new slug of a valid rename plan.
	 *
	 * @param array<int|string, mixed> $plan The transform chain.
	 *
	 * @return array{0: string, 1: string} The old slug and the new slug.
	 *
	 * @throws InvalidArgumentException When the plan is invalid.
	 */
	private static function plannedSlugs(array $plan): array {
		$problems = SchemaSlugRenamePlan::problems(plan: $plan);
		if ($problems !== []) {
			throw new InvalidArgumentException(implode(' ', $problems));
		}

		$step = array_values($plan)[0];

		return [SchemaSlugRenamePlan::slugOf(value: $step['from']), SchemaSlugRenamePlan::slugOf(value: $step['to'])];
	}//end plannedSlugs()

	/**
	 * The other schemas whose references name the old slug, with their rewritten properties.
	 *
	 * Every schema is read, across organisations: a reference that is not
	 * rewritten breaks, whoever owns the schema that holds it.
	 *
	 * @param Schema $schema The schema being renamed.
	 * @param string $from   The old slug.
	 * @param string $to     The new slug.
	 *
	 * @return array<int, array{schema: Schema, properties: array<int|string, mixed>,
	 *     paths: array<int, array{path: array<int, string>, was: string, now: string}>}>
	 */
	private function referenceRewrites(Schema $schema, string $from, string $to): array {
		$rewrites = [];
		foreach ($this->runs->schemaMapper->findAll(_rbac: false, _multitenancy: false) as $candidate) {
			if ((int)$candidate->getId() === (int)$schema->getId()) {
				continue;
			}

			[$properties, $paths] = self::rewriteReferences(properties: $candidate->getProperties(), from: $from, to: $to);
			if ($paths !== []) {
				$rewrites[] = ['schema' => $candidate, 'properties' => $properties, 'paths' => $paths];
			}
		}

		return $rewrites;
	}//end referenceRewrites()







	/**
	 * How many objects the renamed schema holds in its register; 0 when they cannot be counted.
	 *
	 * @param MigrationRequest $request The request.
	 *
	 * @return int The count.
	 */
	private function countObjects(MigrationRequest $request): int {
		try {
			return $this->runs->objects()->count(config: ['filters' => ['register' => $request->registerId, 'schema' => $request->schemaId]]);
		} catch (\Throwable $e) {
			unset($e);
			return 0;
		}
	}//end countObjects()
}//end class
