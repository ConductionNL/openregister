<?php

/**
 * OpenRegister Example Set Change Resolver
 *
 * Finds the object a change describes and works out what it would become,
 * without writing: the read half of ExampleSetChanges.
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
 * Resolves a declared change to its object and the object as the change makes it.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */
class ExampleSetChangeResolver {
	/**
	 * What resolve() answers besides the refusal when a change cannot be made.
	 */
	private const NONE = ['refusal' => '', 'row' => [], 'merged' => [], 'set' => [], 'append' => []];

	/**
	 * Reads the fields a change touches.
	 *
	 * @var ExampleSetChangeFields
	 */
	private readonly ExampleSetChangeFields $fields;

	/**
	 * Reads and writes values at dot paths.
	 *
	 * @var ExampleSetPaths
	 */
	private readonly ExampleSetPaths $paths;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetStore  $store  Register access.
	 * @param ExampleSetValues $values Fills placeholders.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetStore $store,
		private readonly ExampleSetValues $values,
	) {
		$this->paths  = new ExampleSetPaths();
		$this->fields = new ExampleSetChangeFields(store: $store, paths: $this->paths);
	}//end __construct()

	/**
	 * Resolve a change and find its object, without writing.
	 *
	 * @param array<string, mixed> $change  The declared change.
	 * @param array<string, mixed> $context `cast`, `objects` and `today`, as for ExampleSetValues::fill().
	 *
	 * @return array{refusal: string, row: array<string, mixed>, merged: array<string, mixed>, set: array<string, mixed>,
	 *               append: array<string, mixed>, skippable?: bool} The object, the object as the change makes it, and
	 *               the filled `set` and `append`; or why the change cannot be made, and whether an optional change may
	 *               be left out for it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-field-a-schema-keeps-as-json-text-is-sent-as-text-req-exs-012
	 */
	public function resolve(array $change, array $context): array {
		$found = $this->located(change: $change, context: $context);
		if ($found['refusal'] !== '') {
			$refused = array_merge(self::NONE, ['refusal' => $found['refusal']]);
			if ($this->skippable(change: $change, found: $found) === true) {
				$refused['skippable'] = true;
			}

			return $refused;
		}

		return $this->merged(change: $change, found: $found);
	}//end resolve()

	/**
	 * Whether a refused change may be left out: it is marked `optional: true`, names no object of its own
	 * fragment, and found no object at all (the app that holds it is not installed, or the row is not there).
	 * More than one match, or a placeholder that cannot be filled, still refuses.
	 *
	 * @param array<string, mixed> $change The declared change.
	 * @param array<string, mixed> $found  What located() answered.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	private function skippable(array $change, array $found): bool {
		return ($change['optional'] ?? false) === true
			&& is_string($change['object'] ?? null) === false
			&& array_key_exists('row', $found) === true
			&& $found['row'] === null
			&& ($found['matches'] ?? 0) === 0;
	}//end skippable()

	/**
	 * Fill a change's placeholders and find the one object it changes.
	 *
	 * @param array<string, mixed> $change  The declared change.
	 * @param array<string, mixed> $context See resolve().
	 *
	 * @return array{refusal: string, row?: array<string, mixed>|null, fill?: array<string, mixed>, matches?: int} The object and the
	 *                                                                                               filled change, or why
	 *                                                                                               it cannot be made.
	 */
	private function located(array $change, array $context): array {
		$gaps = [];
		$fill = (array) $this->values->fill(value: $this->declaredParts(change: $change), scope: new ExampleSetFillScope(context: $context, gaps: $gaps));
		if ($gaps !== []) {
			return ['refusal' => 'cannot resolve '.implode(', ', array_unique($gaps))];
		}

		$filled = array_merge($change, ['where' => $fill['where']]);
		$found  = $this->target(change: $filled, objects: (array) ($context['objects'] ?? []));
		if ($found === [] && is_string($filled['object'] ?? null) === false) {
			$found = (new ExampleSetPlannedTargets(store: $this->store))->matching(change: $filled, planned: (array) ($context['planned'] ?? []));
		}

		return ['refusal' => $this->refusal(change: $filled, found: $found), 'row' => ($found[0] ?? null), 'fill' => $fill, 'matches' => count($found)];
	}//end located()

	/**
	 * The parts of a change that hold placeholders: `where`, `set` and `append`, each empty when not declared.
	 *
	 * @param array<string, mixed> $change The declared change.
	 *
	 * @return array{where: mixed, set: mixed, append: mixed}
	 */
	private function declaredParts(array $change): array {
		$parts = [];
		foreach (['where', 'set', 'append'] as $part) {
			$parts[$part] = ($change[$part] ?? []);
		}

		return $parts;
	}//end declaredParts()

	/**
	 * Why a change cannot be made on what its target found: none, or more than one object.
	 *
	 * @param array<string, mixed>             $change The declared change, its `where` filled.
	 * @param array<int, array<string, mixed>> $found  What target() found.
	 *
	 * @return string Empty when exactly one object was found.
	 */
	private function refusal(array $change, array $found): string {
		if (count($found) === 1) {
			return '';
		}

		$where = (string) json_encode($change['where'], JSON_UNESCAPED_UNICODE);
		if (count($found) > 1) {
			return count($found).' '.$change['register'].' '.$change['schema'].' rows match '.$where.'; a change needs exactly one to change';
		}

		return $this->noneFound(change: $change, where: $where);
	}//end refusal()

	/**
	 * Why a change whose target found nothing cannot be made.
	 *
	 * @param array<string, mixed> $change The declared change.
	 * @param string               $where  The filled `where`, as JSON.
	 *
	 * @return string
	 */
	private function noneFound(array $change, string $where): string {
		if (is_string($change['object'] ?? null) === true) {
			return 'object "'.$change['object'].'" is not written earlier in this fragment';
		}

		return 'no '.$change['register'].' '.$change['schema'].' with '.$where.' to change';
	}//end noneFound()

	/**
	 * A located change as resolve() answers it: the object, and the object as the change makes it.
	 *
	 * A field the schema keeps as JSON text is changed as its structure and written as text again; so is a text
	 * property the store reads back as a structure, which the change does not have to name.
	 *
	 * @param array<string, mixed> $change The declared change.
	 * @param array<string, mixed> $found  From located(), without a refusal.
	 *
	 * @return array{refusal: string, row: array<string, mixed>, merged: array<string, mixed>, set: array<string, mixed>,
	 *               append: array<string, mixed>}
	 */
	private function merged(array $change, array $found): array {
		$fields = $this->fields->textFields(change: $change, row: $found['row']);
		$row    = $this->paths->withJsonDecoded(row: $found['row'], fields: $fields);
		$set    = (array) $found['fill']['set'];
		$append = (array) $found['fill']['append'];
		$merged = $this->withAppended(row: $this->withSet(row: $row, set: $set), append: $append);
		$merged = $this->paths->withJsonText(row: $merged, fields: $fields);

		return ['refusal' => '', 'row' => $row, 'merged' => $merged, 'set' => $set, 'append' => $append];
	}//end merged()

	/**
	 * The row with every value of a filled `set` at its path.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param array<string, mixed> $set The values by path.
	 *
	 * @return array<string, mixed>
	 */
	private function withSet(array $row, array $set): array {
		foreach ($set as $path => $value) {
			$row = $this->paths->withPath(row: $row, set: new ExampleSetPathValue(path: (string) $path, value: $value));
		}

		return $row;
	}//end withSet()

	/**
	 * The row with every value of a filled `append` in the list at its path, once.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param array<string, mixed> $append The values by list path.
	 *
	 * @return array<string, mixed>
	 */
	private function withAppended(array $row, array $append): array {
		foreach ($append as $path => $value) {
			$list = (array) ($this->paths->atPath(row: $row, path: (string) $path)['value'] ?? []);
			if (in_array($value, $list, true) === false) {
				$list[] = $value;
			}

			$row = $this->paths->withPath(row: $row, set: new ExampleSetPathValue(path: (string) $path, value: array_values($list)));
		}

		return $row;
	}//end withAppended()

	/**
	 * The objects a change describes: the object written earlier in the same
	 * fragment by its key, or every object its `where` finds.
	 *
	 * @param array<string, mixed>                $change  The declared change, its `where` filled.
	 * @param array<string, array<string, mixed>> $objects The fragment's objects so far, by key.
	 *
	 * @return array<int, array<string, mixed>> None, one, or every match; a change is made only on exactly one.
	 */
	private function target(array $change, array $objects): array {
		if (is_string($change['object'] ?? null) === true) {
			return $this->writtenEarlier(change: $change, objects: $objects);
		}

		$where = (array) $change['where'];
		if ($where === []) {
			return [];
		}

		return $this->store->rowsMatching(
			table: new RegisterSchemaRef(register: (string) $change['register'], schema: (string) $change['schema']),
			where: $where
		);
	}//end target()

	/**
	 * The object an earlier change of the same fragment wrote under the change's `object` key.
	 *
	 * @param array<string, mixed>                $change  The declared change, naming its `object`.
	 * @param array<string, array<string, mixed>> $objects The fragment's objects so far, by key.
	 *
	 * @return array<int, array<string, mixed>> The one object as the instance holds it, or none.
	 */
	private function writtenEarlier(array $change, array $objects): array {
		$earlier = ($objects[$change['object']] ?? null);
		if (is_array($earlier) === false) {
			return [];
		}

		return [$this->current(change: $change, earlier: $earlier)];
	}//end writtenEarlier()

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
		$id = $this->store->idOf(row: $earlier);
		if ($id === '') {
			return $earlier;
		}

		$read = $this->store->readRow(ref: new ObjectRef(register: (string) $change['register'], schema: (string) $change['schema'], id: $id));

		return ($read['row'] ?? $earlier);
	}//end current()
}//end class
