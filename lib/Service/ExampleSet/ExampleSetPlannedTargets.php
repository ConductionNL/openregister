<?php

/**
 * The objects declared earlier in an install that a change's `where` describes, for a check.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Matches a change against the stand-ins of objects a check pass declared so far.
 *
 * Only a check passes `planned`: it writes nothing, so a change in one
 * fragment on an object another fragment of the same install creates found
 * nothing on a fresh instance and refused the whole set, although the install
 * writes that object first. The write pass reads the instance, where the
 * earlier fragment has written it by then. The stand-in's own markers are
 * taken off, so the changed object is validated as the declared one would be.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */
final class ExampleSetPlannedTargets {

	/**
	 * The stand-ins in the change's register and schema that its `where` describes.
	 *
	 * @param array<string, mixed>             $change  The declared change, its `where` filled.
	 * @param array<int, array<string, mixed>> $planned Register, schema and stand-in row of every object declared so far.
	 *
	 * @return array<int, array<string, mixed>> None, one, or every match, without the stand-in markers.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function matching(array $change, array $planned): array {
		$where = (array) ($change['where'] ?? []);
		if ($where === []) {
			return [];
		}

		$found = [];
		foreach ($planned as $object) {
			if ($this->matches(object: $object, change: $change) === true) {
				$row = (array) ($object['row'] ?? []);
				unset($row[ExampleSetValues::PLANNED], $row['uuid']);
				$found[] = $row;
			}
		}

		return $found;
	}//end matching()

	/**
	 * Whether a planned object is in the change's table and its row matches the change's `where`.
	 *
	 * Matched the way the instance's rows are matched (ExampleSetStore::rowsMatching).
	 *
	 * @param array<string, mixed> $object The planned object.
	 * @param array<string, mixed> $change The change.
	 *
	 * @return bool
	 */
	private function matches(array $object, array $change): bool {
		if ($this->inTable(object: $object, change: $change) === false) {
			return false;
		}

		return (new ExampleSetRowValues())->rowMatches(row: (array) ($object['row'] ?? []), where: (array) ($change['where'] ?? []));
	}//end matches()

	/**
	 * Whether a planned object is in the register and schema the change names.
	 *
	 * @param array<string, mixed> $object The planned object.
	 * @param array<string, mixed> $change The change.
	 *
	 * @return bool
	 */
	private function inTable(array $object, array $change): bool {
		return ($object['register'] ?? null) === $change['register'] && ($object['schema'] ?? null) === $change['schema'];
	}//end inTable()
}//end class
