<?php

/**
 * Decides whether a register's opt-in share into Files would widen access (#4473).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * Pure decision: may a register folder be shared with a group without showing more than the rules allow?
 *
 * A Nextcloud share cannot carry an object rule, so the share may only exist while
 * every member of the group can already read (and, for `edit`, update) every object
 * of the register through OpenRegister. That is proven only by an explicit grant
 * without a condition on every schema: `public: true`, or an entry for the verb
 * that is the group, `authenticated` or `public`, as a plain string or as
 * `{"group": ...}` with no other key. Anything else refuses: a `match` condition,
 * a grant to other groups only, a schema without rules for the verb (its default
 * depends on instance settings), and multitenancy, which a share cannot follow.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
final class RegisterFilesSharePolicy {

	/**
	 * The configuration key a register declares the share under.
	 */
	public const CONFIG_KEY = 'filesShare';

	/**
	 * Group entries that grant every signed-in member of any group.
	 */
	private const EVERYONE = ['authenticated', 'public'];

	/**
	 * Parse a register's `filesShare` setting.
	 *
	 * @param array<string, mixed> $configuration The register's configuration.
	 *
	 * @return array{group: string, permission: string}|null The setting, or null when off or malformed.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	public function settingOf(array $configuration): ?array {
		$setting = $configuration[self::CONFIG_KEY] ?? null;
		if (is_array($setting) === false) {
			return null;
		}

		$group      = trim((string)($setting['group'] ?? ''));
		$permission = (string)($setting['permission'] ?? 'read');
		if ($group === '' || in_array($permission, ['read', 'edit'], true) === false) {
			return null;
		}

		return ['group' => $group, 'permission' => $permission];
	}//end settingOf()

	/**
	 * Why the share would widen access; an empty list means it may exist.
	 *
	 * @param array{group: string, permission: string} $setting        The parsed setting.
	 * @param array<string, array<string, mixed>|null> $schemas        Authorization block per schema label.
	 * @param bool                                     $multitenancy   Whether multitenancy is on for the instance.
	 *
	 * @return list<string> The refusals, one per schema and verb, in plain words.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	public function refusals(array $setting, array $schemas, bool $multitenancy): array {
		if ($multitenancy === true) {
			return ['multitenancy is on, and a share cannot follow organisation scope'];
		}

		if ($schemas === []) {
			return ['the register has no schemas, so nothing proves the group may read its files'];
		}

		return $this->conditionalGrants(setting: $setting, schemas: $schemas);
	}//end refusals()

	/**
	 * One refusal per schema and verb that does not grant the group the verb without a condition.
	 *
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 * @param array<string, array<string, mixed>|null> $schemas Authorization block per schema label.
	 *
	 * @return list<string> The refusals, in plain words.
	 */
	private function conditionalGrants(array $setting, array $schemas): array {
		$refusals = [];
		foreach ($schemas as $label => $authorization) {
			foreach (self::verbsOf(setting: $setting) as $verb) {
				if ($this->grantsUnconditionally(authorization: $authorization ?? [], verb: $verb, group: $setting['group']) === false) {
					$refusals[] = 'schema ' . $label . ' does not grant ' . $verb . ' to ' . $setting['group'] . ' without a condition';
				}
			}
		}

		return $refusals;
	}//end conditionalGrants()

	/**
	 * The verbs a share with this permission needs: read, plus update for edit.
	 *
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 *
	 * @return list<string> The verbs.
	 */
	private static function verbsOf(array $setting): array {
		if ($setting['permission'] === 'edit') {
			return ['read', 'update'];
		}

		return ['read'];
	}//end verbsOf()

	/**
	 * Whether a schema's authorization block grants a verb to the group without any condition.
	 *
	 * @param array<string, mixed> $authorization The schema's authorization block.
	 * @param string               $verb          The verb (read or update).
	 * @param string               $group         The group id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	public function grantsUnconditionally(array $authorization, string $verb, string $group): bool {
		if (($authorization['public'] ?? null) === true) {
			return true;
		}

		$entries = $authorization[$verb] ?? null;
		if (is_array($entries) === false) {
			return false;
		}

		return self::anyEntryAccepts(entries: $entries, group: $group);
	}//end grantsUnconditionally()

	/**
	 * Whether any of a verb's authorization entries names the group, or everyone, without a condition.
	 *
	 * @param array<array-key, mixed> $entries The verb's authorization entries.
	 * @param string                  $group   The group id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	private static function anyEntryAccepts(array $entries, string $group): bool {
		$accepted = array_merge([$group], self::EVERYONE);
		foreach ($entries as $entry) {
			if (self::acceptsEntry(entry: $entry, accepted: $accepted) === true) {
				return true;
			}
		}

		return false;
	}//end anyEntryAccepts()

	/**
	 * Whether one authorization entry names an accepted group without a condition:
	 * the bare group id, or `{group: <id>}` with no other key.
	 *
	 * @param mixed        $entry    The authorization entry.
	 * @param list<string> $accepted The group ids that count.
	 *
	 * @return bool
	 */
	private static function acceptsEntry(mixed $entry, array $accepted): bool {
		if (is_array($entry) === true && array_keys($entry) === ['group']) {
			$entry = $entry['group'];
		}

		return is_string($entry) === true && in_array($entry, $accepted, true) === true;
	}//end acceptsEntry()
}//end class
