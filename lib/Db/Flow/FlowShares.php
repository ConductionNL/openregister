<?php

/**
 * FlowShares: the shape of a flow's share list, and what it grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use InvalidArgumentException;

/**
 * One share entry is `{type: user|group, id, permission: read|run}`.
 *
 * `run` implies `read`. No permission grants edit: the definition, the share
 * list and `credentialIdentity` stay the owner's (design D4, D8). A group id is
 * a permission principal only; the organisation scoping of every flow query
 * still applies, so a share never crosses a tenant (ADR-002 Rule 1).
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowShares {

	/**
	 * A share with one user.
	 *
	 * @var string
	 */
	public const TYPE_USER = 'user';

	/**
	 * A share with a Nextcloud group, or `authenticated` for everyone.
	 *
	 * @var string
	 */
	public const TYPE_GROUP = 'group';

	/**
	 * See the flow and its definition.
	 *
	 * @var string
	 */
	public const PERMISSION_READ = 'read';

	/**
	 * Trigger the flow; implies read.
	 *
	 * @var string
	 */
	public const PERMISSION_RUN = 'run';

	/**
	 * The pseudo-group every signed-in user is a member of.
	 *
	 * @var string
	 */
	public const EVERYONE = 'authenticated';

	/**
	 * Validate and normalise a share list from a client.
	 *
	 * A malformed entry REFUSES the whole list rather than being dropped:
	 * storing a shorter list would leave the owner believing they granted
	 * access they did not (same posture as the credential shares, 5.5).
	 * Duplicates collapse to one entry with the stronger permission.
	 *
	 * @param mixed $entries The list as sent.
	 *
	 * @return array<int, array{type: string, id: string, permission: string}> The normalised list.
	 *
	 * @throws InvalidArgumentException When the list or an entry is malformed.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public static function normalise(mixed $entries): array {
		if (is_array($entries) === false || array_is_list($entries) === false) {
			throw new InvalidArgumentException('sharedWith must be a list of entries.');
		}

		$byPrincipal = [];
		foreach ($entries as $index => $entry) {
			$clean = self::entry(entry: $entry, index: $index);
			$key   = $clean['type'] . ':' . $clean['id'];
			if (self::replaces(current: ($byPrincipal[$key] ?? null), clean: $clean) === true) {
				$byPrincipal[$key] = $clean;
			}
		}

		return array_values($byPrincipal);
	}//end normalise()

	/**
	 * Whether a cleaned entry takes the place of the one already kept for its principal:
	 * the first entry is kept, and a `run` entry wins over an earlier `read`.
	 *
	 * @param array<string, string>|null $current The entry kept so far, if any.
	 * @param array<string, string>      $clean   The cleaned entry.
	 *
	 * @return bool True when the cleaned entry is kept.
	 */
	private static function replaces(?array $current, array $clean): bool {
		return $current === null || $clean['permission'] === self::PERMISSION_RUN;
	}//end replaces()

	/**
	 * One validated entry.
	 *
	 * @param mixed   $entry The entry as sent.
	 * @param integer $index Its position, for the message.
	 *
	 * @return array{type: string, id: string, permission: string}
	 *
	 * @throws InvalidArgumentException When it is malformed.
	 */
	private static function entry(mixed $entry, int $index): array {
		if (is_array($entry) === false) {
			throw new InvalidArgumentException(sprintf('Share entry %s is not an object.', $index));
		}

		$type = self::entryType(entry: $entry, index: $index);

		$id = ($entry['id'] ?? null);
		if (self::isPrincipalName(value: $id) === false) {
			throw new InvalidArgumentException(sprintf('Share entry %s: id must be a non-empty name without commas.', $index));
		}

		$permission = self::entryPermission(entry: $entry, index: $index);

		return ['type' => $type, 'id' => trim($id), 'permission' => $permission];
	}//end entry()

	/**
	 * A share entry's principal type, refused unless it is `user` or `group`.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param int          $index Its position, for the error message.
	 *
	 * @return string The type.
	 *
	 * @throws InvalidArgumentException When the type is neither.
	 */
	private static function entryType(array $entry, int $index): string {
		$type = ($entry['type'] ?? null);
		if ($type !== self::TYPE_USER && $type !== self::TYPE_GROUP) {
			throw new InvalidArgumentException(sprintf('Share entry %s: type must be "user" or "group".', $index));
		}

		return $type;
	}//end entryType()

	/**
	 * A share entry's permission, `read` when absent, refused unless it is `read` or `run`.
	 *
	 * @param array<mixed> $entry The raw entry.
	 * @param int          $index Its position, for the error message.
	 *
	 * @return string The permission.
	 *
	 * @throws InvalidArgumentException When the permission is neither.
	 */
	private static function entryPermission(array $entry, int $index): string {
		$permission = ($entry['permission'] ?? self::PERMISSION_READ);
		if ($permission !== self::PERMISSION_READ && $permission !== self::PERMISSION_RUN) {
			throw new InvalidArgumentException(sprintf('Share entry %s: permission must be "read" or "run".', $index));
		}

		return $permission;
	}//end entryPermission()

	/**
	 * Whether a value is a principal name the share columns can hold: a non-blank string of at most 255
	 * characters without a comma (a comma would break the `,a,b,` column the list query matches on).
	 *
	 * @param mixed $value The id as sent.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true string $value
	 * @psalm-assert-if-true string $value
	 */
	private static function isPrincipalName(mixed $value): bool {
		if (is_string($value) === false || trim($value) === '') {
			return false;
		}

		return strlen($value) <= 255 && str_contains($value, ',') === false;
	}//end isPrincipalName()

	/**
	 * The `,a,b,` column of one principal type, or null when none.
	 *
	 * @param array<int, array{type: string, id: string, permission: string}> $entries Normalised entries.
	 * @param string                                                          $type    TYPE_USER or TYPE_GROUP.
	 *
	 * @return string|null The column value.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public static function column(array $entries, string $type): ?string {
		$ids = [];
		foreach ($entries as $entry) {
			if (($entry['type'] ?? null) === $type) {
				$ids[] = (string)$entry['id'];
			}
		}

		if ($ids === []) {
			return null;
		}

		return ',' . implode(',', array_values(array_unique($ids))) . ',';
	}//end column()

	/**
	 * Whether the list grants this caller the permission.
	 *
	 * `read` is granted by any entry naming the caller; `run` only by a `run`
	 * entry. Entries that are not well-formed grant nothing.
	 *
	 * @param array|null         $entries    The stored list.
	 * @param string             $uid        The caller.
	 * @param array<int, string> $groupIds   The caller's groups.
	 * @param string             $permission PERMISSION_READ or PERMISSION_RUN.
	 *
	 * @return bool True when granted.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public static function grants(?array $entries, string $uid, array $groupIds, string $permission): bool {
		if ($uid === '' || is_array($entries) === false) {
			return false;
		}

		$ask = ['uid' => $uid, 'groups' => self::withEveryone(groupIds: $groupIds), 'permission' => $permission];
		$granting = array_filter($entries, static fn (mixed $entry): bool => self::entryGrants(entry: $entry, ask: $ask));

		return $granting !== [];
	}//end grants()

	/**
	 * Whether one stored entry names the caller and carries the permission asked for
	 * (`run` also grants `read`).
	 *
	 * @param mixed                                                         $entry The stored entry.
	 * @param array{uid: string, groups: array<int, string>, permission: string} $ask   The caller, their groups and the permission.
	 *
	 * @return bool True when the entry grants it.
	 */
	private static function entryGrants(mixed $entry, array $ask): bool {
		if (is_array($entry) === false || self::names(entry: $entry, ask: $ask) === false) {
			return false;
		}

		return $ask['permission'] === self::PERMISSION_READ || ($entry['permission'] ?? null) === self::PERMISSION_RUN;
	}//end entryGrants()

	/**
	 * The caller's groups plus the everyone pseudo-group.
	 *
	 * @param array<int, string> $groupIds The caller's Nextcloud groups.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public static function withEveryone(array $groupIds): array {
		$groups   = array_values(array_filter($groupIds, static fn (mixed $groupId): bool => is_string($groupId) === true && $groupId !== ''));
		$groups[] = self::EVERYONE;

		return array_values(array_unique($groups));
	}//end withEveryone()

	/**
	 * Whether one entry names the caller, directly or through a group.
	 *
	 * @param array                                                               $entry The entry.
	 * @param array{uid: string, groups: array<int, string>, permission: string} $ask   The caller, their groups (everyone included) and the permission.
	 *
	 * @return bool
	 */
	private static function names(array $entry, array $ask): bool {
		$id = ($entry['id'] ?? null);
		if (is_string($id) === false || $id === '') {
			return false;
		}

		return match ($entry['type'] ?? null) {
			self::TYPE_USER => $id === $ask['uid'],
			self::TYPE_GROUP => in_array($id, $ask['groups'], true),
			default => false,
		};
	}//end names()
}//end class
