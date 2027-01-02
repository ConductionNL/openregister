<?php

/**
 * The shape an `edges` block of a lifecycle annotation has to have.
 *
 * Edges mode reads a lifecycle's transitions from a definition object (change
 * lifecycle-edges-read-from-a-definition-object). This is the save-time shape
 * check of the block only; whether the definition schema exists, and whether
 * an object finds exactly one definition, are runtime concerns.
 *
 * NOT WIRED into LifecycleAnnotationValidator yet, on purpose: accepting an
 * `edges` block before the engine and the save-path listeners enforce it would
 * let a schema declare moves nothing holds. It is wired with the resolver
 * (tasks 2 and 3 of the change).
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Shape-checks the `edges` block and refuses a second mode beside it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 *
 * @psalm-suppress UnusedClass
 */
final class LifecycleEdgesValidator {

	use LifecycleErrorBuilding;

	/**
	 * The edge key names an `edges.keys` map may rename.
	 *
	 * @var list<string>
	 */
	public const EDGE_KEYS = ['id', 'from', 'to', 'label', 'authorization', 'requires', 'actions', 'inputs'];

	/**
	 * The shape each `edges` key must have and the error its malformed value gets, in check order.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const MAP_SHAPES = [
		'schema'       => ['string', 'x-openregister-lifecycle.edges.schema must be a string.'],
		'list'         => ['string', 'x-openregister-lifecycle.edges.list must be a string.'],
		'match'        => ['stringMap', 'x-openregister-lifecycle.edges.match must map definition properties to object property names.'],
		'where'        => ['scalarMap', 'x-openregister-lifecycle.edges.where must map definition properties to constant values.'],
		'matchIfEmpty' => ['scalarMap', 'x-openregister-lifecycle.edges.matchIfEmpty must map definition properties to constant values.'],
	];

	/**
	 * The errors of an annotation that declares `edges`.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors (empty = valid).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function validate(array $annotation): array {
		$edges = ($annotation['edges'] ?? null);
		if (is_array($edges) === false) {
			return [$this->error(code: 'lifecycle-edges-malformed', message: 'x-openregister-lifecycle.edges must be an object.')];
		}

		return array_merge(
			$this->modeConflicts(annotation: $annotation),
			$this->missingKeys(edges: $edges),
			$this->malformedMaps(edges: $edges),
			$this->malformedKeys(keys: ($edges['keys'] ?? [])),
			(new LifecycleEdgesOptionsCheck())->errors(edges: $edges)
		);
	}//end validate()

	/**
	 * Refuse `edges` beside another lifecycle mode on the same field.
	 *
	 * @param array<string, mixed> $annotation The normalised annotation block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function modeConflicts(array $annotation): array {
		$errors = [];
		foreach (['transitions', 'graph', 'provider'] as $rival) {
			$value = ($annotation[$rival] ?? null);
			if ($value === null || $value === [] || $value === '') {
				continue;
			}

			$errors[] = $this->modeConflict(rival: $rival);
		}

		return $errors;
	}//end modeConflicts()

	/**
	 * The error for `edges` declared beside one other lifecycle mode.
	 *
	 * @param string $rival The other mode: transitions, graph or provider.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private function modeConflict(string $rival): array {
		$message = sprintf(
			'x-openregister-lifecycle declares both `edges` and `%s`. A field has one lifecycle mode: '
			. 'read the transitions from the definition object or declare them here, not both.',
			$rival
		);
		return $this->error(code: 'lifecycle-edges-mode-conflict', message: $message);
	}//end modeConflict()

	/**
	 * Refuse a missing or empty `schema`, `match` or `list`.
	 *
	 * @param array<mixed> $edges The `edges` block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function missingKeys(array $edges): array {
		$errors = [];
		foreach (['schema', 'match', 'list'] as $key) {
			$value = ($edges[$key] ?? null);
			if ($value === null || $value === '' || $value === []) {
				$message = sprintf('x-openregister-lifecycle.edges is missing required key "%s".', $key);
				$errors[] = $this->error(code: 'lifecycle-edges-missing-key', message: $message);
			}
		}

		return $errors;
	}//end missingKeys()

	/**
	 * Refuse a `schema` or `list` that is not a string, and a `match`, `where` or `matchIfEmpty` that is not a map of scalars.
	 *
	 * @param array<mixed> $edges The `edges` block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function malformedMaps(array $edges): array {
		$errors = [];
		foreach (self::MAP_SHAPES as $key => [$shape, $message]) {
			if (isset($edges[$key]) === true && $this->hasShape(value: $edges[$key], shape: $shape) === false) {
				$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
			}
		}

		return $errors;
	}//end malformedMaps()

	/**
	 * Whether a value has the shape a `MAP_SHAPES` entry asks for.
	 *
	 * @param mixed  $value The declared value.
	 * @param string $shape `string`, `stringMap` or `scalarMap`.
	 *
	 * @return bool
	 */
	private function hasShape(mixed $value, string $shape): bool {
		return match ($shape) {
			'string' => is_string($value),
			'stringMap' => $this->isStringMap(map: $value),
			default => $this->isScalarMap(map: $value),
		};
	}//end hasShape()

	/**
	 * Refuse a `keys` map that is not an object of known edge keys to non-empty strings.
	 *
	 * @param mixed $keys The declared `keys` value.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function malformedKeys(mixed $keys): array {
		if ($keys === []) {
			return [];
		}

		if ($this->isStringMap(map: $keys) === false) {
			return [$this->error(code: 'lifecycle-edges-malformed', message: 'x-openregister-lifecycle.edges.keys must map edge keys to property names.')];
		}

		return $this->unknownKeys(keys: $keys);
	}//end malformedKeys()

	/**
	 * Refuse a `keys` map that names edge keys outside the known ones.
	 *
	 * @param array<string, string> $keys The declared `keys` map.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function unknownKeys(array $keys): array {
		$unknown = array_diff(array_keys($keys), self::EDGE_KEYS);
		if ($unknown === []) {
			return [];
		}

		$message = sprintf(
			'x-openregister-lifecycle.edges.keys names unknown edge key(s) %s; known are %s.',
			implode(', ', $unknown),
			implode(', ', self::EDGE_KEYS)
		);

		return [$this->error(code: 'lifecycle-edges-malformed', message: $message)];
	}//end unknownKeys()

	/**
	 * Whether the value is a non-list array of non-empty strings.
	 *
	 * @param mixed $map The value.
	 *
	 * @return bool
	 */
	private function isStringMap(mixed $map): bool {
		if (is_array($map) === false || array_is_list($map) === true) {
			return false;
		}

		foreach ($map as $value) {
			if (self::isNonEmptyString(value: $value) === false) {
				return false;
			}
		}

		return true;
	}//end isStringMap()

	/**
	 * Whether the value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNonEmptyString()

	/**
	 * Whether the value is a non-list array of scalars.
	 *
	 * @param mixed $map The value.
	 *
	 * @return bool
	 */
	private function isScalarMap(mixed $map): bool {
		if (self::isMapOrEmpty(value: $map) === false) {
			return false;
		}

		foreach ($map as $value) {
			if (is_scalar($value) === false) {
				return false;
			}
		}

		return true;
	}//end isScalarMap()

	/**
	 * Whether the value is an empty array or a non-list array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array $value
	 * @phpstan-assert-if-true array $value
	 */
	private static function isMapOrEmpty(mixed $value): bool {
		return is_array($value) === true && ($value === [] || array_is_list($value) === false);
	}//end isMapOrEmpty()
}//end class
