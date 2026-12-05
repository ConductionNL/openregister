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
 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * Pure helpers over a schema's `properties` and a migration plan.
 *
 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
 */
final class PropertyRenameDeclarations {

	/**
	 * The report key a migration run keeps the declarations it changed under.
	 *
	 * @var string
	 */
	public const REPORT_KEY = 'propertyRenames';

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
	 * @spec openspec/changes/modelling-rename-without-loss/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
	 */
	public static function declare(array $properties, array $plan): array {
		$record = ['added' => [], 'retire' => [], 'before' => []];
		foreach ($plan as $step) {
			if (is_array($step) === false || ($step['op'] ?? null) !== 'rename') {
				continue;
			}

			$from = (string)($step['from'] ?? '');
			$to   = (string)($step['to'] ?? '');
			if ($from === '' || $to === '' || $from === $to
				|| array_key_exists($from, $properties) === false
				|| array_key_exists($to, $properties) === true
			) {
				continue;
			}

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
	 * Whether a record changed anything.
	 *
	 * @param array<string, mixed>|null $record The record from {@see declare()}, or null.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public static function changed(?array $record): bool {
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
	public static function retire(array $properties, array $record): array {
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
	public static function restore(array $properties, array $record): array {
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
