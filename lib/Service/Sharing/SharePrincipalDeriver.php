<?php

/**
 * Share-principal deriver.
 *
 * Validates a `sharedWith[]` list and recomputes the two derived scalar lists
 * (`sharedUsers`, `sharedGroups`) that the RBAC predicates match.
 *
 * WHY two representations of one fact exist at all: the RBAC match operator
 * `$contains` compares SCALARS, so it cannot test membership of the
 * object-shaped `sharedWith` entries (`{type, id, permission}`); and a match
 * clause resolves WHOLE tokens and cannot build `"user:" + $userId`, so a single
 * prefixed list would be unmatchable by `$userId` too. Two unprefixed lists let
 * both predicates be expressed with the EXISTING vocabulary:
 *
 *   {"sharedUsers":  {"$contains": "$userId"}}
 *   {"sharedGroups": {"$contains": "$user.groups"}}
 *
 * The hazard that creates is drift: a stale derived list is an access-control
 * bug in whichever direction it is stale — it either hides an object from
 * someone entitled to it, or shows it to someone who is not. So the derived
 * lists are ALWAYS recomputed here and any client-supplied value is discarded.
 * They are outputs, never inputs.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

/**
 * Validates share lists and derives the scalar principal lists RBAC matches.
 */
class SharePrincipalDeriver implements SharePrincipalDeriverInterface {

	/**
	 * Principal kind naming a Nextcloud user.
	 *
	 * @var string
	 */
	public const TYPE_USER = 'user';

	/**
	 * Principal kind naming a Nextcloud group.
	 *
	 * @var string
	 */
	public const TYPE_GROUP = 'group';

	/**
	 * Recompute the derived principal lists on an object body.
	 *
	 * Call this on EVERY write. Any `sharedUsers` / `sharedGroups` the caller
	 * supplied is discarded and replaced — they are derived, and accepting them
	 * would let a client grant itself access without appearing in `sharedWith`.
	 *
	 * An absent or malformed `sharedWith` yields two EMPTY lists rather than
	 * leaving whatever was there before, so a share list cleared by an update
	 * cannot leave stale principals behind still granting access.
	 *
	 * @param array<string, mixed> $object The object body being written.
	 *
	 * @return array<string, mixed> The body with the derived lists recomputed.
	 */
	public function apply(array $object): array {
		$entries = $this->validEntries(sharedWith: ($object[self::PROP_SHARED_WITH] ?? null));

		$users = [];
		$groups = [];

		foreach ($entries as $entry) {
			if ($entry['type'] === self::TYPE_USER) {
				$users[] = $entry['id'];
				continue;
			}

			$groups[] = $entry['id'];
		}

		// Deduplicate: the same principal listed twice must not appear twice in
		// the predicate's haystack. array_values keeps them JSON arrays rather
		// than objects with gappy keys, which jsonb containment would not match.
		$object[self::PROP_SHARED_USERS] = array_values(array_unique($users));
		$object[self::PROP_SHARED_GROUPS] = array_values(array_unique($groups));

		return $object;
	}//end apply()

	/**
	 * The entries of a share list that are well-formed enough to grant anything.
	 *
	 * Fails closed per entry: an unknown `type`, a missing/blank/non-string `id`,
	 * or a non-array entry is DROPPED rather than stored, so a malformed entry
	 * can never widen access. Dropping one entry does not invalidate the others.
	 *
	 * @param mixed $sharedWith The raw `sharedWith` value.
	 *
	 * @return array<int, array{type: string, id: string, permission: string|null}> Valid entries.
	 */
	public function validEntries(mixed $sharedWith): array {
		if (is_array($sharedWith) === false) {
			return [];
		}

		$valid = [];
		foreach ($sharedWith as $entry) {
			$kept = self::validEntry(entry: $entry);
			if ($kept !== null) {
				$valid[] = $kept;
			}
		}

		return $valid;
	}//end validEntries()

	/**
	 * One share entry with a known type and a non-blank id, trimmed; null when it is dropped.
	 *
	 * @param mixed $entry One entry of the share list.
	 *
	 * @return array{type: string, id: string, permission: string|null}|null The entry.
	 */
	private static function validEntry(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$type = self::knownType(entry: $entry);
		$id = self::nonBlankId(entry: $entry);
		if ($type === null || $id === null) {
			return null;
		}

		return [
			'type' => $type,
			'id' => $id,
			'permission' => self::permissionOf(entry: $entry),
		];
	}//end validEntry()

	/**
	 * The entry's type when it is a user or a group, else null.
	 *
	 * @param array<string, mixed> $entry One share entry.
	 *
	 * @return string|null The type.
	 */
	private static function knownType(array $entry): ?string {
		$type = ($entry['type'] ?? null);
		if ($type !== self::TYPE_USER && $type !== self::TYPE_GROUP) {
			return null;
		}

		return $type;
	}//end knownType()

	/**
	 * The entry's id, trimmed, or null when it is missing, blank or not a string.
	 *
	 * @param array<string, mixed> $entry One share entry.
	 *
	 * @return string|null The id.
	 */
	private static function nonBlankId(array $entry): ?string {
		$id = ($entry['id'] ?? null);
		if (is_string($id) === false || trim($id) === '') {
			return null;
		}

		return trim($id);
	}//end nonBlankId()

	/**
	 * The entry's permission, or null when it names none as a string.
	 *
	 * @param array<string, mixed> $entry One share entry.
	 *
	 * @return string|null The permission.
	 */
	private static function permissionOf(array $entry): ?string {
		$permission = ($entry['permission'] ?? null);
		if (is_string($permission) === false) {
			return null;
		}

		return $permission;
	}//end permissionOf()

	/**
	 * Whether a principal holds one of the given permissions on a share list.
	 *
	 * The RBAC predicate can only grant VISIBILITY — it matches the derived
	 * lists and knows nothing about the permission verb. Anything that enforces
	 * a verb (the flow trigger endpoint refusing a `read`-only recipient) has to
	 * read the rich list, which is what this answers.
	 *
	 * @param ShareGrantee   $grantee The acting user id and the acting user's group ids.
	 * @param ShareListCheck $check   The raw `sharedWith` value and the permissions that satisfy the check.
	 *        null is a MEANINGFUL permission, not sloppiness: a share entry that
	 *        carries no explicit permission has `permission => null`, and both
	 *        callers pass `['use', null]` to mean "an unqualified share counts
	 *        as 'use'". Narrowing the permissions to string[] would silently
	 *        stop matching those entries.
	 *
	 * @return bool True when a matching principal holds one of the permissions.
	 */
	public function grants(ShareGrantee $grantee, ShareListCheck $check): bool {
		return $grantee->holdsAnyOf(entries: $this->validEntries(sharedWith: $check->sharedWith), permissions: $check->permissions);
	}//end grants()

	/**
	 * Whether a valid entry of the share list names the user, or one of their groups, with one of the permissions.
	 *
	 * @param string             $userId      The user; an empty id is granted nothing.
	 * @param array<int, string> $groups      The user's groups.
	 * @param mixed              $sharedWith  The raw share list.
	 * @param array<int, mixed>  $permissions The permissions that grant (null for an entry without one).
	 *
	 * @return bool True when an entry grants.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-a-brokered-credential-carries-a-principal-share-list
	 */
	public function grantsAnyOf(string $userId, array $groups, mixed $sharedWith, array $permissions): bool {
		return $this->grants(
			grantee: new ShareGrantee(userId: $userId, groups: $groups),
			check: new ShareListCheck(sharedWith: $sharedWith, permissions: $permissions)
		);
	}//end grantsAnyOf()
}//end class
