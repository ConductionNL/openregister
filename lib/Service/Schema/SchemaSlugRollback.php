<?php

/**
 * SchemaSlugRollback — undoes a `renameSchema` migration run.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;

/**
 * Restores the slug, the former slugs and the rewritten references a slug rename run recorded.
 *
 * Split off SchemaSlugRename, which builds one in its constructor and hands it
 * its rollback.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaSlugRollback {

	/**
	 * Reads and writes values at a path in a schema's properties.
	 *
	 * @var SchemaPropertyPaths
	 */
	private readonly SchemaPropertyPaths $paths;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Schema lookup and persistence.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
	) {
		$this->paths = new SchemaPropertyPaths();
	}//end __construct()

	/**
	 * Undo a slug rename run: restore the slug, the former slugs and the rewritten references.
	 *
	 * A reference or slug that changed since the rename is left as it is and counted as a conflict.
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
		$recorded = (($run->getReport() ?? [])[SchemaSlugRename::REPORT_KEY] ?? null);
		if (is_array($recorded) === false) {
			throw new InvalidArgumentException('This run did not rename a schema.');
		}

		$tally = ['restored' => 0, 'conflicts' => 0];
		foreach (($recorded['references'] ?? []) as $reference) {
			foreach ($this->restoreReferences(reference: $reference) as $key => $count) {
				$tally[$key] += $count;
			}
		}

		$tally[$this->restoreSlug(run: $run, recorded: $recorded)]++;

		return $tally;
	}//end rollback()

	/**
	 * Put the old slug and former slugs back on the renamed schema, unless its slug changed since.
	 *
	 * @param SchemaRun            $run      The slug rename run.
	 * @param array<string, mixed> $recorded The run's rename report.
	 *
	 * @return string The tally key: `restored`, or `conflicts` when the slug was left as it is.
	 */
	private function restoreSlug(SchemaRun $run, array $recorded): string {
		$schema = $this->schemaMapper->find(id: $run->getSchemaId(), _rbac: false, _multitenancy: false);
		if ($schema->getSlug() !== (string)$recorded['to']) {
			return 'conflicts';
		}

		$schema->setSlug((string)$recorded['from']);
		$schema->setFormerSlugs($recorded['formerSlugs'] ?? null);
		$this->schemaMapper->update($schema);

		return 'restored';
	}//end restoreSlug()

	/**
	 * Put the old reference back on each recorded path that still holds the rewritten one.
	 *
	 * @param mixed $reference The recorded schema id and changes.
	 *
	 * @return array{restored: int, conflicts: int} What was restored and what was left.
	 */
	private function restoreReferences(mixed $reference): array {
		if (is_array($reference) === false) {
			return ['restored' => 0, 'conflicts' => 0];
		}

		$schema = $this->referencedSchema(reference: $reference);
		if ($schema === null) {
			return ['restored' => 0, 'conflicts' => 1];
		}

		[$properties, $tally] = $this->restoredPaths(properties: $schema->getProperties(), reference: $reference);
		if ($tally['restored'] > 0) {
			$schema->setProperties($properties);
			$this->schemaMapper->update($schema);
		}

		return $tally;
	}//end restoreReferences()

	/**
	 * The schema a recorded reference was rewritten in; null when it was deleted since the rename.
	 *
	 * @param array<string, mixed> $reference The recorded schema id and changes.
	 *
	 * @return Schema|null The schema.
	 */
	private function referencedSchema(array $reference): ?Schema {
		try {
			return $this->schemaMapper->find(id: (int)($reference['schemaId'] ?? 0), _rbac: false, _multitenancy: false);
		} catch (\Throwable $gone) {
			// A schema deleted since the rename has no reference left to restore.
			unset($gone);
			return null;
		}
	}//end referencedSchema()

	/**
	 * The properties with the old reference back on each recorded path that still holds the rewritten one.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param array<string, mixed>     $reference  The recorded schema id and changes: path, value before and after.
	 *
	 * @return array{0: array<int|string, mixed>, 1: array{restored: int, conflicts: int}} The properties and the counts.
	 */
	private function restoredPaths(array $properties, array $reference): array {
		$tally = ['restored' => 0, 'conflicts' => 0];
		foreach ($this->recordedPaths(reference: $reference) as $change) {
			$path = ($change['path'] ?? null);
			if (is_array($path) === true && $this->paths->valueAt(properties: $properties, path: $path) === ($change['now'] ?? null)) {
				$this->paths->setAt(properties: $properties, path: $path, value: (string)($change['was'] ?? ''));
				$tally['restored']++;
				continue;
			}

			$tally['conflicts']++;
		}

		return [$properties, $tally];
	}//end restoredPaths()

	/**
	 * The recorded changes of a reference; none when the record holds no list of them.
	 *
	 * @param array<string, mixed> $reference The recorded schema id and changes.
	 *
	 * @return array<int|string, mixed> The changes.
	 */
	private function recordedPaths(array $reference): array {
		$paths = ($reference['paths'] ?? []);
		if (is_array($paths) === false) {
			return [];
		}

		return $paths;
	}//end recordedPaths()
}//end class
