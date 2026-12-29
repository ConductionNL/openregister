<?php

/**
 * The declared extras of a graph-mode lifecycle: forms, side moves and reopen.
 *
 * Graph mode derives its ordered moves from FK-scoped sibling rows. What the
 * order cannot express is declared beside it on the `graph` block: a `form`
 * whose values are written with a move, `sideMoves` that set a second field
 * (suspend, resume) and freeze the ordered graph while set, and a `reopen`
 * out of a terminal state. This class holds the pure rules for those three;
 * TransitionEngine reads the siblings, checks the caller and saves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use RuntimeException;

/**
 * Forms, side moves and reopen on a graph-mode lifecycle.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Three declarations, each normalised defensively
 * because a malformed one must offer nothing rather than fail the read.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class GraphMoveCatalogue {

	/**
	 * The action name of a declared reopen.
	 */
	public const REOPEN = 'reopen';

	/**
	 * The action a reopen requires when it names none.
	 */
	public const REOPEN_REQUIRES = 'manage';

	/**
	 * The published fields a side move leaves empty: it requires no permission, has no description and asks no inputs.
	 *
	 * @var array{requires: null, description: null, inputs: array{}}
	 */
	private const SIDE_MOVE_EXTRAS = [
		'requires'    => null,
		'description' => null,
		'inputs'      => [],
	];

	/**
	 * A declared form as `{properties, required}`, or null when none (or a malformed one) is declared.
	 *
	 * @param mixed $form The `form` declaration.
	 *
	 * @return array{properties: list<string>, required: list<string>}|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function form(mixed $form): ?array {
		if (is_array($form) === false) {
			return null;
		}

		$properties = self::names(values: ($form['properties'] ?? null));
		if ($properties === []) {
			return null;
		}

		return ['properties' => $properties, 'required' => self::requiredOf(required: ($form['required'] ?? []), properties: $properties)];
	}//end form()

	/**
	 * The non-empty strings of a declared list, in order; none when it is not a list.
	 *
	 * @param mixed $values The declared list.
	 *
	 * @return list<string>
	 */
	private static function names(mixed $values): array {
		if (is_array($values) === false) {
			return [];
		}

		return array_values(array_filter($values, static fn (mixed $value): bool => self::isName(value: $value)));
	}//end names()

	/**
	 * The declared required properties that the form actually names.
	 *
	 * @param mixed        $required   The `required` declaration.
	 * @param list<string> $properties The form's properties.
	 *
	 * @return list<string>
	 */
	private static function requiredOf(mixed $required, array $properties): array {
		return array_values(
			array_filter(
				(array)$required,
				static fn (mixed $r): bool => is_string($r) === true && in_array($r, $properties, true) === true
			)
		);
	}//end requiredOf()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isName(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isName()

	/**
	 * A declaration's non-empty string value under a key, or null.
	 *
	 * @param array<array-key, mixed> $declaration The declaration.
	 * @param string                  $key         The key.
	 *
	 * @return string|null
	 */
	private static function text(array $declaration, string $key): ?string {
		$value = ($declaration[$key] ?? null);
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end text()

	/**
	 * Whether the graph, a side move or the reopen declares a form: whether any action takes a payload.
	 *
	 * @param array<string, mixed> $graph The `graph` block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function declaresForms(array $graph): bool {
		$forms   = array_column($this->sideMoves(graph: $graph), 'form');
		$forms[] = $this->form(form: ($graph['form'] ?? null));
		$forms[] = ($this->reopen(graph: $graph)['form'] ?? null);

		return array_filter($forms, static fn (?array $form): bool => $form !== null) !== [];
	}//end declaresForms()

	/**
	 * The form of an ordered graph move: the graph's `form`, unless it applies to final targets only.
	 *
	 * @param array<string, mixed> $graph       The `graph` block.
	 * @param bool                 $targetFinal Whether the move's target is a terminal state.
	 *
	 * @return array{properties: list<string>, required: list<string>}|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function moveForm(array $graph, bool $targetFinal): ?array {
		$declared = ($graph['form'] ?? null);
		if (is_array($declared) === true && ($declared['on'] ?? 'any') === 'final' && $targetFinal === false) {
			return null;
		}

		return $this->form(form: $declared);
	}//end moveForm()

	/**
	 * A published action with its form: the `form` itself, and its properties as `inputs`.
	 *
	 * An action without a form is answered unchanged, so a graph that declares
	 * none publishes exactly what it did before.
	 *
	 * @param array<string, mixed>                                       $action The published action.
	 * @param array{properties: list<string>, required: list<string>}|null $form   The action's form.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function withForm(array $action, ?array $form): array {
		if ($form === null) {
			return $action;
		}

		$inputs = [];
		foreach ($form['properties'] as $property) {
			$inputs[] = ['field' => $property, 'required' => in_array($property, $form['required'], true)];
		}

		$action['inputs'] = $inputs;
		$action['form'] = $form;
		return $action;
	}//end withForm()

	/**
	 * The posted values a form accepts.
	 *
	 * A key the form does not name is a malformed request; a required value
	 * that is absent or empty refuses the move, naming the property.
	 *
	 * @param array{properties: list<string>, required: list<string>}|null $form   The action's form.
	 * @param array<string, mixed>                                       $data   The posted values.
	 * @param string                                                     $action The action name.
	 *
	 * @return array<string, mixed> The values to write with the move.
	 *
	 * @throws InvalidTransitionInputException When a key is not in the form.
	 * @throws RuntimeException When a required value is missing.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function acceptedValues(?array $form, array $data, string $action): array {
		$unknown = self::unknownKeys(data: $data, properties: ($form['properties'] ?? []));
		if ($unknown !== []) {
			throw new InvalidTransitionInputException(
				message: sprintf('Transition "%s" does not accept input field(s): "%s".', $action, implode('", "', $unknown)),
				fields: $unknown
			);
		}

		$missing = self::missingValues(data: $data, required: ($form['required'] ?? []));
		if ($missing !== []) {
			throw new RuntimeException(
				sprintf('Transition "%s" is missing required form value(s): "%s".', $action, implode('", "', $missing))
			);
		}

		return $data;
	}//end acceptedValues()

	/**
	 * The posted keys a form does not name.
	 *
	 * @param array<string, mixed> $data       The posted values.
	 * @param list<string>         $properties The form's properties.
	 *
	 * @return list<string>
	 */
	private static function unknownKeys(array $data, array $properties): array {
		return array_values(array_map('strval', array_diff(array_keys($data), $properties)));
	}//end unknownKeys()

	/**
	 * The required properties whose posted value is absent, null or empty.
	 *
	 * @param array<string, mixed> $data     The posted values.
	 * @param list<string>         $required The form's required properties.
	 *
	 * @return list<string>
	 */
	private static function missingValues(array $data, array $required): array {
		return array_values(
			array_filter(
				$required,
				static fn (string $property): bool => array_key_exists($property, $data) === false || $data[$property] === null || $data[$property] === ''
			)
		);
	}//end missingValues()

	/**
	 * Whether a side move that sets its field to true holds it there: the ordered graph is frozen.
	 *
	 * @param array<string, mixed> $graph The `graph` block.
	 * @param array<string, mixed> $data  The object's data.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function frozen(array $graph, array $data): bool {
		foreach ($this->sideMoves(graph: $graph) as $sideMove) {
			if ($sideMove['field'] !== null && $sideMove['set'] === true && ($data[$sideMove['field']] ?? false) === true) {
				return true;
			}
		}

		return false;
	}//end frozen()

	/**
	 * The side moves offered on an object in a non-terminal state.
	 *
	 * A side move with a field is offered while its field is not at its value.
	 * One without a field (a term change: a form, no field) is offered only
	 * while the graph is not frozen.
	 *
	 * @param array<string, mixed> $graph   The `graph` block.
	 * @param array<string, mixed> $data    The object's data.
	 * @param string               $current The object's current state.
	 *
	 * @return list<array{published: array<string, mixed>, write: array<string, mixed>, form: array|null}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function sideMoveCandidates(array $graph, array $data, string $current): array {
		$candidates = [];
		foreach ($this->offeredSideMoves(graph: $graph, data: $data) as $name => $sideMove) {
			$published    = ['action' => $name, 'to' => $current, 'label' => $sideMove['label']] + self::SIDE_MOVE_EXTRAS;
			$candidates[] = [
				'published' => $this->withForm(action: $published, form: $sideMove['form']),
				'write'     => $sideMove['write'],
				'form'      => $sideMove['form'],
			];
		}

		return $candidates;
	}//end sideMoveCandidates()

	/**
	 * The side moves offered in the object's current data, each with what it writes.
	 *
	 * A field-less side move is left out while the graph is frozen, and any
	 * side move whose field is already at its value is left out.
	 *
	 * @param array<string, mixed> $graph The `graph` block.
	 * @param array<string, mixed> $data  The object's data.
	 *
	 * @return array<string, array{field: string|null, set: bool, label: string, form: array|null, write: array<string, mixed>}>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function offeredSideMoves(array $graph, array $data): array {
		$frozen  = $this->frozen(graph: $graph, data: $data);
		$offered = [];
		foreach ($this->sideMoves(graph: $graph) as $name => $sideMove) {
			if ($sideMove['field'] === null && $frozen === true) {
				continue;
			}

			$write = self::sideMoveWrite(sideMove: $sideMove, data: $data);
			if ($write !== null) {
				$offered[$name] = $sideMove + ['write' => $write];
			}
		}

		return $offered;
	}//end offeredSideMoves()

	/**
	 * What a side move writes: its field at its value, nothing for a field-less one, or null when already there.
	 *
	 * @param array{field: string|null, set: bool, label: string, form: array|null} $sideMove The side move.
	 * @param array<string, mixed>                                                     $data     The object's data.
	 *
	 * @return array<string, bool>|null Null when the side move is not on offer.
	 */
	private static function sideMoveWrite(array $sideMove, array $data): ?array {
		if ($sideMove['field'] === null) {
			return [];
		}

		if ((bool)($data[$sideMove['field']] ?? false) === $sideMove['set']) {
			return null;
		}

		return [$sideMove['field'] => $sideMove['set']];
	}//end sideMoveWrite()

	/**
	 * The declared reopen, normalised, or null when the graph declares none.
	 *
	 * @param array<string, mixed> $graph The `graph` block.
	 *
	 * @return array{to: mixed, requires: string, label: string, form: array|null}|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function reopen(array $graph): ?array {
		$reopen = ($graph['reopen'] ?? null);
		if (is_array($reopen) === false) {
			return null;
		}

		return [
			'to' => ($reopen['to'] ?? 'first'),
			'requires' => self::requirement(reopen: $reopen),
			'label' => (self::text(declaration: $reopen, key: 'label') ?? 'Reopen'),
			'form' => $this->form(form: ($reopen['form'] ?? null)),
		];
	}//end reopen()

	/**
	 * The action a reopen requires: its declared one, or REOPEN_REQUIRES when it names none (or a blank one).
	 *
	 * @param array<array-key, mixed> $reopen The `reopen` declaration.
	 *
	 * @return string
	 */
	private static function requirement(array $reopen): string {
		$requires = ($reopen['requires'] ?? null);
		if (is_string($requires) === true && trim($requires) !== '') {
			return $requires;
		}

		return self::REOPEN_REQUIRES;
	}//end requirement()

	/**
	 * The sibling a reopen moves to: the first, the one with a uuid, or the first matching a filter.
	 *
	 * @param mixed              $target   The reopen's `to`: 'first', a sibling uuid, or a `{property: value}` filter.
	 * @param list<ObjectEntity> $siblings The ordered siblings.
	 *
	 * @return ObjectEntity|null The target, or null when none matches.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function reopenTarget(mixed $target, array $siblings): ?ObjectEntity {
		if ($target === 'first') {
			return ($siblings[0] ?? null);
		}

		foreach ($siblings as $sibling) {
			if ($this->matches(sibling: $sibling, target: $target) === true) {
				return $sibling;
			}
		}

		return null;
	}//end reopenTarget()

	/**
	 * Whether a sibling is the reopen target: its uuid, or every filter value equal.
	 *
	 * @param ObjectEntity $sibling The sibling.
	 * @param mixed        $target  A sibling uuid or a `{property: value}` filter.
	 *
	 * @return bool
	 */
	private function matches(ObjectEntity $sibling, mixed $target): bool {
		if (is_string($target) === true) {
			return $target !== '' && (string)$sibling->getUuid() === $target;
		}

		if (is_array($target) === false || $target === []) {
			return false;
		}

		return self::holdsAll(data: $sibling->getObject(), filter: $target);
	}//end matches()

	/**
	 * Whether data holds every filter value, strictly equal.
	 *
	 * @param array<array-key, mixed> $data   The sibling's data.
	 * @param array<array-key, mixed> $filter The `{property: value}` filter.
	 *
	 * @return bool
	 */
	private static function holdsAll(array $data, array $filter): bool {
		foreach ($filter as $property => $value) {
			if (array_key_exists((string)$property, $data) === false || $data[(string)$property] !== $value) {
				return false;
			}
		}

		return true;
	}//end holdsAll()

	/**
	 * The declared side moves, normalised; malformed entries are left out.
	 *
	 * @param array<string, mixed> $graph The `graph` block.
	 *
	 * @return array<string, array{field: string|null, set: bool, label: string, form: array|null}>
	 */
	private function sideMoves(array $graph): array {
		$declared = ($graph['sideMoves'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		$sideMoves = [];
		foreach ($declared as $name => $sideMove) {
			if (self::isName(value: $name) === true && is_array($sideMove) === true) {
				$sideMoves[$name] = $this->sideMove(name: (string)$name, declared: $sideMove);
			}
		}

		return $sideMoves;
	}//end sideMoves()

	/**
	 * One well-formed side move, normalised: a blank field is none, a blank label is the name.
	 *
	 * @param string                  $name     The side move's name.
	 * @param array<array-key, mixed> $declared Its declaration.
	 *
	 * @return array{field: string|null, set: bool, label: string, form: array|null}
	 */
	private function sideMove(string $name, array $declared): array {
		return [
			'field' => self::text(declaration: $declared, key: 'field'),
			'set' => (($declared['set'] ?? true) === true),
			'label' => (self::text(declaration: $declared, key: 'label') ?? $name),
			'form' => $this->form(form: ($declared['form'] ?? null)),
		];
	}//end sideMove()
}//end class
