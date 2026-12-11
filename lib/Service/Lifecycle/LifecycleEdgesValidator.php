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

			$message = sprintf(
				'x-openregister-lifecycle declares both `edges` and `%s`. A field has one lifecycle mode: '
				. 'read the transitions from the definition object or declare them here, not both.',
				$rival
			);
			$errors[] = $this->error(code: 'lifecycle-edges-mode-conflict', message: $message);
		}

		return $errors;
	}//end modeConflicts()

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
		foreach (['schema', 'list'] as $key) {
			if (isset($edges[$key]) === true && is_string($edges[$key]) === false) {
				$message = sprintf('x-openregister-lifecycle.edges.%s must be a string.', $key);
				$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
			}
		}

		if (isset($edges['match']) === true && $this->isStringMap(map: $edges['match']) === false) {
			$message = 'x-openregister-lifecycle.edges.match must map definition properties to object property names.';
			$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
		}

		foreach (['where', 'matchIfEmpty'] as $key) {
			if (isset($edges[$key]) === true && $this->isScalarMap(map: $edges[$key]) === false) {
				$message = sprintf('x-openregister-lifecycle.edges.%s must map definition properties to constant values.', $key);
				$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
			}
		}

		return $errors;
	}//end malformedMaps()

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
	}//end malformedKeys()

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
			if (is_string($value) === false || $value === '') {
				return false;
			}
		}

		return true;
	}//end isStringMap()

	/**
	 * Whether the value is a non-list array of scalars.
	 *
	 * @param mixed $map The value.
	 *
	 * @return bool
	 */
	private function isScalarMap(mixed $map): bool {
		if (is_array($map) === false || ($map !== [] && array_is_list($map) === true)) {
			return false;
		}

		foreach ($map as $value) {
			if (is_scalar($value) === false) {
				return false;
			}
		}

		return true;
	}//end isScalarMap()
}//end class
