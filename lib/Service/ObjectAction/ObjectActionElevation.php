<?php

/**
 * The scoped elevation an action may declare, and why a declaration is refused.
 *
 * ```json
 * "elevate": [ { "register": "publication", "schema": "publication", "verbs": ["create", "update"] } ]
 * ```
 *
 * After the person's right on the subject and the precondition have passed,
 * a write inside the run that hits a listed `(register, schema, verb)` and that
 * the person's own rights refuse may be retried as the system. Nothing else
 * is ever elevated. The save refuses a wildcard in any position, and refuses
 * `elevate` on an action no authorization rule grants, since an elevated
 * action open to everyone is a privilege escalation by configuration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

/**
 * Reads and shape-checks `elevate` declarations.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */
final class ObjectActionElevation {

	/**
	 * The verbs an `elevate` entry may name.
	 *
	 * @var list<string>
	 */
	public const VERBS = ['create', 'update', 'delete'];

	/**
	 * Groups that admit everyone or every signed-in user, so never a grant for an elevated action.
	 *
	 * @var list<string>
	 */
	private const BROADCAST_GROUPS = ['public', 'authenticated', ''];

	/**
	 * The refusal for an elevated action that everyone may run; both placeholders are the action key.
	 *
	 * @var string
	 */
	private const OPEN_GRANT_REFUSAL = 'Action "%s": "elevate" needs an authorization rule granting "%s"; '
		. 'an elevated action open to everyone is a privilege escalation.';

	/**
	 * Refusals about one action's `elevate`.
	 *
	 * @param ObjectActionEntry         $action        The action key and its declared entry.
	 * @param array<string, mixed>|null $authorization The authorization block; null skips the grant check.
	 *
	 * @return list<string> The refusals.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public static function refusals(ObjectActionEntry $action, ?array $authorization): array {
		if (array_key_exists('elevate', $action->definition) === false) {
			return [];
		}

		$refusal = (self::shapeRefusal(action: $action) ?? self::firstEntryRefusal(key: $action->key, entries: $action->definition['elevate']));
		if ($refusal !== null) {
			return [$refusal];
		}

		return self::grantRefusals(key: $action->key, authorization: $authorization);
	}//end refusals()

	/**
	 * Why the declared elevation has the wrong shape or mode, or null.
	 *
	 * @param ObjectActionEntry $action The action, declaring `elevate`.
	 *
	 * @return string|null The refusal.
	 */
	private static function shapeRefusal(ObjectActionEntry $action): string|null {
		$elevate = $action->definition['elevate'];
		if (is_array($elevate) === false || array_is_list($elevate) === false || $elevate === []) {
			return sprintf('Action "%s": "elevate" must be a non-empty list of {register, schema, verbs}.', $action->key);
		}

		if (($action->definition['mode'] ?? 'sync') === 'async') {
			return sprintf('Action "%s": an elevated action runs sync; a queued run would execute after its elevation has ended.', $action->key);
		}

		return null;
	}//end shapeRefusal()

	/**
	 * The refusal of the first malformed elevation entry, or null.
	 *
	 * @param string            $key     The action key.
	 * @param array<int, mixed> $entries The elevation entries.
	 *
	 * @return string|null The refusal.
	 */
	private static function firstEntryRefusal(string $key, array $entries): ?string {
		foreach ($entries as $entry) {
			$refusal = self::entryRefusal(key: $key, entry: $entry);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end firstEntryRefusal()

	/**
	 * Refuse an elevation no authorization rule grants.
	 *
	 * @param string                    $key           The action key.
	 * @param array<string, mixed>|null $authorization The authorization block; null skips the check.
	 *
	 * @return list<string> The refusals.
	 */
	private static function grantRefusals(string $key, ?array $authorization): array {
		if ($authorization === null) {
			return [];
		}

		$rules = (array)($authorization[$key] ?? []);
		if ($rules !== [] && self::grantsEveryone(rules: $rules) === false) {
			return [];
		}

		return [sprintf(self::OPEN_GRANT_REFUSAL, $key, $key)];
	}//end grantRefusals()

	/**
	 * Whether a rule list grants a broadcast group: everyone (`public`), every signed-in user (`authenticated`), or the empty group.
	 *
	 * @param array<mixed> $rules The rules granting the action.
	 *
	 * @return bool True when one rule names a broadcast group.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	private static function grantsEveryone(array $rules): bool {
		foreach ($rules as $rule) {
			$group = $rule;
			if (is_array($rule) === true) {
				$group = ($rule['group'] ?? null);
			}

			if (is_string($group) === true && in_array(trim($group), self::BROADCAST_GROUPS, true) === true) {
				return true;
			}
		}

		return false;
	}//end grantsEveryone()

	/**
	 * The `elevate` entries of a declaration, normalised.
	 *
	 * @param array<string, mixed> $definition The declared entry.
	 *
	 * @return list<array{register: string, schema: string, verbs: list<string>}> The entries.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	public static function entriesOf(array $definition): array {
		$elevate = [];
		foreach ((array)($definition['elevate'] ?? []) as $entry) {
			if (is_array($entry) === false) {
				continue;
			}

			$elevate[] = [
				'register' => (string)($entry['register'] ?? ''),
				'schema' => (string)($entry['schema'] ?? ''),
				'verbs' => array_values(array_map('strval', (array)($entry['verbs'] ?? []))),
			];
		}

		return $elevate;
	}//end entriesOf()

	/**
	 * The refusal one `elevate` entry earns.
	 *
	 * @param string $key   The action key.
	 * @param mixed  $entry The entry.
	 *
	 * @return string|null The refusal.
	 */
	private static function entryRefusal(string $key, mixed $entry): ?string {
		if (is_array($entry) === false) {
			return sprintf('Action "%s": every "elevate" entry must be {register, schema, verbs}.', $key);
		}

		if (self::hasWildcard(entry: $entry) === true) {
			return sprintf('Action "%s": "elevate" may not use a wildcard.', $key);
		}

		return self::grantEntryRefusal(key: $key, entry: $entry);
	}//end entryRefusal()

	/**
	 * The refusal for an entry's register, schema or verbs.
	 *
	 * @param string $key   The action key.
	 * @param array  $entry The entry.
	 *
	 * @return string|null The refusal, or null when the grant is well-formed.
	 */
	private static function grantEntryRefusal(string $key, array $entry): ?string {
		if (self::namesRegisterAndSchema(entry: $entry) === false) {
			return sprintf('Action "%s": every "elevate" entry must name a register and a schema.', $key);
		}

		if (self::hasOnlyKnownVerbs(verbs: ($entry['verbs'] ?? null)) === false) {
			return sprintf('Action "%s": "elevate" verbs may only be %s.', $key, implode(', ', self::VERBS));
		}

		return null;
	}//end grantEntryRefusal()

	/**
	 * Whether an entry names a non-empty register and schema.
	 *
	 * @param array $entry The entry.
	 *
	 * @return bool True when both are non-empty strings.
	 */
	private static function namesRegisterAndSchema(array $entry): bool {
		foreach (['register', 'schema'] as $field) {
			if (is_string($entry[$field] ?? null) === false || trim((string)$entry[$field]) === '') {
				return false;
			}
		}

		return true;
	}//end namesRegisterAndSchema()

	/**
	 * Whether a verbs value is a non-empty list of known verbs.
	 *
	 * @param mixed $verbs The entry's verbs.
	 *
	 * @return bool True when every verb is known.
	 */
	private static function hasOnlyKnownVerbs(mixed $verbs): bool {
		return is_array($verbs) === true && $verbs !== [] && array_diff($verbs, self::VERBS) === [];
	}//end hasOnlyKnownVerbs()

	/**
	 * Whether any field of an entry holds a wildcard.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return bool True when one does.
	 */
	private static function hasWildcard(array $entry): bool {
		$named = [($entry['register'] ?? null), ($entry['schema'] ?? null)];
		if (is_array($entry['verbs'] ?? null) === true) {
			$named = array_merge($named, $entry['verbs']);
		}

		foreach ($named as $value) {
			if (is_string($value) === true && str_contains($value, '*') === true) {
				return true;
			}
		}

		return false;
	}//end hasWildcard()
}//end class
