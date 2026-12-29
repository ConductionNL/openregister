<?php

/**
 * The shape of the optional `pin` and `defaults` keys of a lifecycle `edges` block.
 *
 * Change lifecycle-edges-pin-and-defaults: `pin` names the object property that
 * holds a definition id, `defaults` gives values for edge keys an edge leaves out.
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
 * Refuses a malformed `edges.pin` or `edges.defaults`.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleEdgesOptionsCheck {

	use LifecycleErrorBuilding;

	/**
	 * The edge keys `edges.defaults` may fill when an edge does not set them.
	 *
	 * @var list<string>
	 */
	public const DEFAULTABLE_KEYS = ['label', 'authorization', 'requires', 'actions', 'inputs'];

	/**
	 * Errors for the block's `pin` and `defaults`, empty when both are absent or well formed.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function errors(array $edges): array {
		return array_merge($this->malformedPin(edges: $edges), $this->malformedDefaults(defaults: ($edges['defaults'] ?? [])));
	}//end errors()

	/**
	 * Refuse a `pin` that is not a non-empty property name.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function malformedPin(array $edges): array {
		if (array_key_exists('pin', $edges) === false || (is_string($edges['pin']) === true && $edges['pin'] !== '')) {
			return [];
		}

		$message = 'x-openregister-lifecycle.edges.pin must name the object property that holds the definition id.';
		return [$this->error(code: 'lifecycle-edges-malformed', message: $message)];
	}//end malformedPin()

	/**
	 * Refuse `defaults` that are not an object, fill an unknown key or give a key the wrong kind of value.
	 *
	 * @param mixed $defaults The declared `defaults` value.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function malformedDefaults(mixed $defaults): array {
		if ($defaults === []) {
			return [];
		}

		if (is_array($defaults) === false || array_is_list($defaults) === true) {
			return [$this->error(code: 'lifecycle-edges-malformed', message: 'x-openregister-lifecycle.edges.defaults must map edge keys to values.')];
		}

		return array_merge($this->unknownKeys(defaults: $defaults), $this->wrongKinds(defaults: $defaults));
	}//end malformedDefaults()

	/**
	 * Refuse defaults for keys an edge cannot take from them.
	 *
	 * @param array<string, mixed> $defaults The declared defaults.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function unknownKeys(array $defaults): array {
		$unknown = array_diff(array_keys($defaults), self::DEFAULTABLE_KEYS);
		if ($unknown === []) {
			return [];
		}

		$message = sprintf(
			'x-openregister-lifecycle.edges.defaults names edge key(s) %s it cannot fill; it fills %s.',
			implode(', ', $unknown),
			implode(', ', self::DEFAULTABLE_KEYS)
		);

		return [$this->error(code: 'lifecycle-edges-malformed', message: $message)];
	}//end unknownKeys()

	/**
	 * Refuse a `label` or `requires` that is not a non-empty string, and `actions` or `inputs` that is not a list.
	 *
	 * @param array<string, mixed> $defaults The declared defaults.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 */
	private function wrongKinds(array $defaults): array {
		return array_merge($this->notNonEmptyStrings(defaults: $defaults), $this->notLists(defaults: $defaults));
	}//end wrongKinds()

	/**
	 * Refuse a `label` or `requires` that is not a non-empty string.
	 *
	 * @param array<string, mixed> $defaults The declared defaults.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function notNonEmptyStrings(array $defaults): array {
		$errors = [];
		foreach (['label', 'requires'] as $key) {
			if (isset($defaults[$key]) === true && (is_string($defaults[$key]) === false || $defaults[$key] === '')) {
				$message = sprintf('x-openregister-lifecycle.edges.defaults.%s must be a non-empty string.', $key);
				$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
			}
		}

		return $errors;
	}//end notNonEmptyStrings()

	/**
	 * Refuse `actions` or `inputs` that is not a list.
	 *
	 * @param array<string, mixed> $defaults The declared defaults.
	 *
	 * @return array<int, array{code: string, message: string}> List of errors.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function notLists(array $defaults): array {
		$errors = [];
		foreach (['actions', 'inputs'] as $key) {
			$list = ($defaults[$key] ?? []);
			if (is_array($list) === false || array_is_list($list) === false) {
				$message = sprintf('x-openregister-lifecycle.edges.defaults.%s must be a list.', $key);
				$errors[] = $this->error(code: 'lifecycle-edges-malformed', message: $message);
			}
		}

		return $errors;
	}//end notLists()
}//end class
