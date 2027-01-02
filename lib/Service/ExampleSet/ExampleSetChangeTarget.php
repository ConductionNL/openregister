<?php

/**
 * OpenRegister Example Set Change Target
 *
 * Finds the object a declared change is made on: the object the fragment wrote
 * earlier under the change's `object` key, or every object its `where` finds
 * on the instance, or among the stand-ins of objects declared so far.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Finds the objects a change describes.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */
final class ExampleSetChangeTarget {

	/**
	 * Constructor.
	 *
	 * @param ExampleSetStore $store Register access.
	 */
	public function __construct(
		private readonly ExampleSetStore $store,
	) {
	}//end __construct()

	/**
	 * The objects a change describes, on the instance or else among the planned stand-ins.
	 *
	 * @param array<string, mixed> $change  The declared change, its `where` filled.
	 * @param array<string, mixed> $context `objects` (the fragment's objects so far, by key) and `planned`.
	 *
	 * @return array<int, array<string, mixed>> None, one, or every match.
	 */
	public function of(array $change, array $context): array {
		$found = $this->earlierOrMatching(change: $change, objects: (array) ($context['objects'] ?? []));
		if ($found === [] && is_string($change['object'] ?? null) === false) {
			$found = (new ExampleSetPlannedTargets())->matching(change: $change, planned: (array) ($context['planned'] ?? []));
		}

		return $found;
	}//end of()

	/**
	 * The objects a change describes: the object written earlier in the same
	 * fragment by its key, or every object its `where` finds.
	 *
	 * @param array<string, mixed>                $change  The declared change, its `where` filled.
	 * @param array<string, array<string, mixed>> $objects The fragment's objects so far, by key.
	 *
	 * @return array<int, array<string, mixed>> None, one, or every match; a change is made only on exactly one.
	 */
	private function earlierOrMatching(array $change, array $objects): array {
		if (is_string($change['object'] ?? null) === true) {
			return $this->earlierObject(change: $change, objects: $objects);
		}

		$where = (array) $change['where'];
		if ($where === []) {
			return [];
		}

		return $this->store->rowsMatching(
			table: new RegisterSchemaRef(register: (string) $change['register'], schema: (string) $change['schema']),
			where: $where
		);
	}//end earlierOrMatching()

	/**
	 * The object a change names by the key it was written under earlier in the fragment.
	 *
	 * @param array<string, mixed>                $change  The declared change, naming its object by key.
	 * @param array<string, array<string, mixed>> $objects The fragment's objects so far, by key.
	 *
	 * @return array<int, array<string, mixed>> None when the key was not written, else the one object.
	 */
	private function earlierObject(array $change, array $objects): array {
		$earlier = ($objects[$change['object']] ?? null);
		if (is_array($earlier) === false) {
			return [];
		}

		return [$this->current(change: $change, earlier: $earlier)];
	}//end earlierObject()

	/**
	 * The object a change names, as the instance holds it now; the row the set wrote when the instance has none.
	 *
	 * A change is applied by writing the whole object with its fields set. The
	 * row the fragment wrote earlier is how the object stood BEFORE the
	 * fragment's earlier changes to it, so writing over that row put back
	 * every field those changes had set: of several changes on one object only
	 * the last one stayed, and the read-back reported the others as written
	 * but not kept. The row on the instance carries them. A check writes
	 * nothing, so there the row the set would write is the object; a read that
	 * fails keeps that row too, as before.
	 *
	 * @param array<string, mixed> $change  The declared change.
	 * @param array<string, mixed> $earlier The row the fragment wrote earlier under the change's `object` key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	private function current(array $change, array $earlier): array {
		$id = (new ExampleSetRowValues())->idOf(row: $earlier);
		if ($id === '') {
			return $earlier;
		}

		$read = $this->store->readRow(ref: new ObjectRef(register: (string) $change['register'], schema: (string) $change['schema'], id: $id));

		return ($read['row'] ?? $earlier);
	}//end current()
}//end class
