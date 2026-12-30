<?php

/**
 * PropertyRenameDeclarations — keep a schema's declared properties in step with a field rename.
 *
 * A `rename` step moves each object's value from `from` to `to`, but an object
 * is stored in its schema's own table, one column per declared property. A value
 * under a name the schema does not declare has no column and is dropped on save.
 * So the run declares `to` (with the definition of `from`) before it moves any
 * value, retires `from` once every object moved, and a rollback puts the
 * definitions back before it restores the values.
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
 * @spec openspec/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;

/**
 * Keeps a schema's declared properties in step with the field renames of a migration run.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
 */
final class PropertyRenameDeclarations {

	/**
	 * The report key a migration run keeps the declarations it changed under.
	 *
	 * @var string
	 */
	public const REPORT_KEY = 'propertyRenames';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface|null $schemaMapper Schema lookup and persistence; null for the pure helpers only.
	 */
	public function __construct(private readonly ?SchemaMapperInterface $schemaMapper = null) {
	}//end __construct()

	/**
	 * Declare the targets of a plan's field renames on the schema, before any value moves.
	 *
	 * @param int                      $schemaId The schema id.
	 * @param array<int|string, mixed> $plan     The transform chain.
	 *
	 * @return array<string, mixed> The report entry recording what was declared; empty when nothing was.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function declareTargets(int $schemaId, array $plan): array {
		if ($this->schemaMapper === null) {
			return [];
		}

		$schema   = $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		$declared = $this->declare(properties: $schema->getProperties(), plan: $plan);
		if ($this->changed(record: $declared['record']) === false) {
			return [];
		}

		$schema->setProperties($declared['properties']);
		$this->schemaMapper->update($schema);

		return [self::REPORT_KEY => $declared['record']];
	}//end declareTargets()

	/**
	 * Retire the renamed-away properties of a run that completed without a failure.
	 *
	 * @param SchemaRun $run The finished run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function retireAfter(SchemaRun $run): void {
		$report = ($run->getReport() ?? []);
		$record = ($report[self::REPORT_KEY] ?? null);
		if ($this->schemaMapper === null
			|| $run->getState() !== SchemaRun::STATE_COMPLETED
			|| $this->changed(record: $record) === false
			|| (int)($report['failed'] ?? 0) > 0
		) {
			return;
		}

		$schema = $this->schemaMapper->find(id: $run->getSchemaId(), _rbac: false, _multitenancy: false);
		$schema->setProperties($this->retire(properties: $schema->getProperties(), record: $record));
		$this->schemaMapper->update($schema);
	}//end retireAfter()

	/**
	 * Put back the definitions a run's field renames changed, before its values are restored.
	 *
	 * @param SchemaRun $run The run being rolled back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function restoreBefore(SchemaRun $run): void {
		$record = (($run->getReport() ?? [])[self::REPORT_KEY] ?? null);
		if ($this->schemaMapper === null || $this->changed(record: $record) === false) {
			return;
		}

		$schema = $this->schemaMapper->find(id: $run->getSchemaId(), _rbac: false, _multitenancy: false);
		$schema->setProperties($this->restore(properties: $schema->getProperties(), record: $record));
		$this->schemaMapper->update($schema);
	}//end restoreBefore()

	/**
	 * Declare the target of every rename whose source is declared and whose target is not.
	 *
	 * Steps are applied in order, so a chain `a -> b`, `b -> c` declares `b` and then `c`.
	 * A rename whose target is already declared changes nothing here: the schema was
	 * edited for it beforehand, and that edit is the administrator's.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param array<int|string, mixed> $plan       The transform chain.
	 *
	 * @return array{properties: array<int|string, mixed>, record: array{added: list<string>, retire: list<string>, before: array<string, mixed>}}
	 *         The properties to save, and what was changed (empty lists when nothing was).
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
	 */
	public function declare(array $properties, array $plan): array {
		$record = ['added' => [], 'retire' => [], 'before' => []];
		foreach ($plan as $step) {
			$rename = $this->undeclaredRename(step: $step, properties: $properties);
			if ($rename === null) {
				continue;
			}

			[$from, $to]       = $rename;
			$properties[$to]   = $properties[$from];
			$record['added'][] = $to;
			if (array_key_exists($from, $record['before']) === false) {
				$record['before'][$from] = $properties[$from];
			}

			$record['retire'][] = $from;
		}//end foreach

		return ['properties' => $properties, 'record' => $record];
	}//end declare()

	/**
	 * The source and target of a rename step whose source is declared and whose target is not.
	 *
	 * @param mixed                    $step       The step.
	 * @param array<int|string, mixed> $properties The properties as they stand.
	 *
	 * @return array{0: string, 1: string}|null The two names, or null when the step declares nothing.
	 */
	private function undeclaredRename(mixed $step, array $properties): ?array {
		if (is_array($step) === false || ($step['op'] ?? null) !== 'rename') {
			return null;
		}

		$pair = [(string)($step['from'] ?? ''), (string)($step['to'] ?? '')];
		if ($this->isUndeclaredPair(pair: $pair, properties: $properties) === false) {
			return null;
		}

		return $pair;
	}//end undeclaredRename()

	/**
	 * Whether a from/to pair renames a property that exists to a name that is free.
	 *
	 * @param array{0: string, 1: string} $pair       The from and to names.
	 * @param array<int|string, mixed>    $properties The properties as they stand.
	 *
	 * @return bool True when the rename is declarable.
	 */
	private function isUndeclaredPair(array $pair, array $properties): bool {
		[$from, $to] = $pair;
		return $from !== '' && $to !== '' && $from !== $to
			&& array_key_exists($from, $properties) === true
			&& array_key_exists($to, $properties) === false;
	}//end isUndeclaredPair()

	/**
	 * Whether a record changed anything.
	 *
	 * @param array<string, mixed>|null $record The record from {@see declare()}, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function changed(?array $record): bool {
		return is_array($record) === true && empty($record['added']) === false;
	}//end changed()

	/**
	 * Drop the renamed-away properties once every value moved.
	 *
	 * Only a source this run declared a target for is dropped, and only while that
	 * target is still declared: a schema edited since keeps what the edit left.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param array<string, mixed>     $record     The record from {@see declare()}.
	 *
	 * @return array<int|string, mixed> The properties.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function retire(array $properties, array $record): array {
		foreach (($record['retire'] ?? []) as $index => $from) {
			$to = ($record['added'][$index] ?? null);
			if ($to !== null && array_key_exists((string)$to, $properties) === true) {
				unset($properties[(string)$from]);
			}
		}

		return $properties;
	}//end retire()

	/**
	 * Put the definitions back the way they were before the run.
	 *
	 * Each source comes back with its recorded definition when it is missing, and
	 * each target this run added is dropped, so the restored values have their
	 * column again and the schema reads as before.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param array<string, mixed>     $record     The record from {@see declare()}.
	 *
	 * @return array<int|string, mixed> The properties.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function restore(array $properties, array $record): array {
		foreach (($record['before'] ?? []) as $from => $definition) {
			if (array_key_exists((string)$from, $properties) === false) {
				$properties[(string)$from] = $definition;
			}
		}

		foreach (($record['added'] ?? []) as $to) {
			unset($properties[(string)$to]);
		}

		return $properties;
	}//end restore()
}//end class
