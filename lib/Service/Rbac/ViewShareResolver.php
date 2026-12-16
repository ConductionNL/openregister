<?php

/**
 * Who may see a saved view, and what they may do to it (ledger row 9.4).
 *
 * A view had `isPublic`, `isDefault` and `favoredBy` and nothing in between: it
 * was private or it was everyone's, so a department could not have a view of
 * its own. nextcloud-vue's control has specified "a group multiselect and a
 * read or write mode per selected group" for as long as it has existed and said
 * the persistence was "proposed in the OpenRegister repo" without naming a
 * change. This is that half.
 *
 * THE DECISION IS HERE AND THE QUERY IS NOT. Whether a caller may see a view,
 * and at which level, is a rule over four values: the owner, the public flag,
 * the share list and the caller's groups. Keeping it in one pure place means it
 * can be tested against a table of views rather than against a database, and
 * that the list endpoint, the update guard and the delete guard cannot answer
 * it three different ways.
 *
 * 🔴 `write` DOES NOT MEAN OWNER. A write member may change what the view
 * SHOWS: its query, its presentation and its alert. They may not change who
 * else sees it, who owns it, or whether it exists. That distinction is the
 * whole reason the mode is two words rather than a boolean, and it is the one
 * a guard written as `if (canWrite) { save($everything); }` silently loses: a
 * member would hand themselves the view by rewriting `owner`, or lock the owner
 * out by rewriting `sharedWith`, and the audit would show a legitimate update.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;

/**
 * Resolves a caller's access to a saved view, and validates a share list.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
class ViewShareResolver implements ViewShareResolverInterface {

	/**
	 * The access levels, widest first.
	 *
	 * @var string
	 */
	public const ACCESS_OWNER = 'owner';

	/**
	 * A member of a group shared in `write` mode.
	 *
	 * @var string
	 */
	public const ACCESS_WRITE = 'write';

	/**
	 * A member of a group shared in `read` mode, or anybody on a public view.
	 *
	 * @var string
	 */
	public const ACCESS_READ = 'read';

	/**
	 * The modes a share may carry.
	 *
	 * @var string[]
	 */
	public const MODES = [self::ACCESS_READ, self::ACCESS_WRITE];

	/**
	 * The fields a `write` member may change.
	 *
	 * Everything about what the view SHOWS, and nothing about who sees it. See
	 * the class docblock: this list is the difference between a share and a
	 * handover.
	 *
	 * @var string[]
	 */
	public const WRITABLE_BY_MEMBER = ['query', 'presentation', 'alert'];

	/**
	 * How `canonical()` reads each field; any other field compares as a key-sorted value.
	 *
	 * @var array<string, string>
	 */
	private const CANONICAL_FORMS = [
		'name'        => 'string',
		'description' => 'string',
		'owner'       => 'string',
		'isPublic'    => 'bool',
		'isDefault'   => 'bool',
		'sharedWith'  => 'shares',
	];

	/**
	 * The access a caller holds on one view.
	 *
	 * OWNER WINS, then write, then read, and an administrator is resolved as an
	 * owner by the caller rather than here: this answers what the VIEW grants,
	 * and an administrator reaches it because they are an administrator, not
	 * because the view said so. Mixing the two would put `owner` on a row an
	 * administrator does not own and cannot hand back.
	 *
	 * @param array<string, mixed> $view  The view, as the entity serialises it.
	 * @param ViewerReach          $reach The caller and their group ids.
	 *
	 * @return string|null One of owner, write, read, or null when the view grants nothing.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function accessOf(array $view, ViewerReach $reach): ?string {
		if (self::ownedBy(view: $view, reach: $reach) === true) {
			return self::ACCESS_OWNER;
		}

		return $this->sharedAccess(view: $view, reach: $reach) ?? self::publicAccess(view: $view);
	}//end accessOf()

	/**
	 * Whether the caller owns the view.
	 *
	 * @param array<string, mixed> $view  The view, as the entity serialises it.
	 * @param ViewerReach          $reach The caller and their group ids.
	 *
	 * @return bool
	 */
	private static function ownedBy(array $view, ViewerReach $reach): bool {
		return $reach->userId !== '' && (string)($view['owner'] ?? '') === $reach->userId;
	}//end ownedBy()

	/**
	 * The access a public view gives anybody: read, or null when the view is not public.
	 *
	 * @param array<string, mixed> $view The view, as the entity serialises it.
	 *
	 * @return string|null
	 */
	private static function publicAccess(array $view): ?string {
		if (($view['isPublic'] ?? false) === true) {
			return self::ACCESS_READ;
		}

		return null;
	}//end publicAccess()

	/**
	 * The widest access a view's shares give the caller, or null when none names them.
	 *
	 * The widest share that names the caller or one of their groups. A
	 * caller reached read by name and write by a group holds write: the
	 * shares are ways in, not ceilings on each other.
	 *
	 * @param array<string, mixed> $view  The view.
	 * @param ViewerReach          $reach The caller and their group ids.
	 *
	 * @return string|null Write, read, or null.
	 */
	private function sharedAccess(array $view, ViewerReach $reach): ?string {
		$best = null;
		foreach ($this->sharesOf(view: $view) as $share) {
			if ($this->shareNames(share: $share, reach: $reach) === false) {
				continue;
			}

			if ($share['mode'] === self::ACCESS_WRITE) {
				return self::ACCESS_WRITE;
			}

			$best = self::ACCESS_READ;
		}

		return $best;
	}//end sharedAccess()

	/**
	 * Whether one share names the caller, by user id or by one of their groups.
	 *
	 * @param array{group?: string, user?: string, mode: string} $share The share.
	 * @param ViewerReach                                        $reach The caller and their group ids.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-10-30-saved-view-user-shares/tasks.md#task-1
	 */
	private function shareNames(array $share, ViewerReach $reach): bool {
		if (isset($share['user']) === true) {
			return $reach->userId !== '' && $share['user'] === $reach->userId;
		}

		return in_array($share['group'], $reach->groups, true);
	}//end shareNames()

	/**
	 * One share's target as a single string, `user:<uid>` or the group id.
	 *
	 * @param array{group?: string, user?: string, mode: string} $share The share.
	 *
	 * @return string
	 */
	private function targetKey(array $share): string {
		if (isset($share['user']) === true) {
			return 'user:'.$share['user'];
		}

		return $share['group'];
	}//end targetKey()

	/**
	 * Whether this reach may change the shares, the owner, or delete the view.
	 *
	 * @param array<string, mixed> $view  The view.
	 * @param ViewerReach          $reach The caller and whether they administer the instance.
	 *
	 * @return bool True for the owner and for an administrator.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function mayAdministerAs(array $view, ViewerReach $reach): bool {
		if ($reach->isAdmin === true) {
			return true;
		}

		return ($reach->userId !== '' && (string)($view['owner'] ?? '') === $reach->userId);
	}//end mayAdministerAs()

	/**
	 * The fields of an update whose value differs from the stored view.
	 *
	 * The edit screen sends the whole view on every save, so judging the fields
	 * a body CARRIES would refuse a member on fields they never touched. The
	 * comparison is by value: an equal `query` with its keys in another order,
	 * or the same shares in another order, is not a change.
	 *
	 * @param array<string, mixed> $update The fields being written.
	 * @param array<string, mixed> $view   The stored view, as the entity serialises it.
	 *
	 * @return array<string, mixed> The fields that change, with their new values.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function changedFields(array $update, array $view): array {
		$changed = [];
		foreach ($update as $field => $value) {
			$field = (string)$field;
			if ($this->canonical(field: $field, value: $value) !== $this->canonical(field: $field, value: ($view[$field] ?? null))) {
				$changed[$field] = $value;
			}
		}

		return $changed;
	}//end changedFields()

	/**
	 * One field's value in a form two equal values share.
	 *
	 * @param string $field The field.
	 * @param mixed  $value Its value.
	 *
	 * @return mixed
	 */
	private function canonical(string $field, mixed $value): mixed {
		return match (self::CANONICAL_FORMS[$field] ?? 'keys') {
			'string' => (string)($value ?? ''),
			'bool' => (bool)$value,
			'shares' => $this->canonicalShares(value: $value),
			default => $this->sortedKeys(value: $value),
		};
	}//end canonical()

	/**
	 * A `sharedWith` value as a sorted list of target-and-mode keys.
	 *
	 * @param mixed $value The `sharedWith` value.
	 *
	 * @return array<int, string> The keys, sorted.
	 */
	private function canonicalShares(mixed $value): array {
		$shares = array_map(
			fn (array $share): string => $this->targetKey(share: $share).'|'.$share['mode'],
			$this->sharesOf(view: ['sharedWith' => $value])
		);
		sort($shares);

		return $shares;
	}//end canonicalShares()

	/**
	 * A value with every object's keys sorted; lists keep their order.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function sortedKeys(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		$value = array_map(fn ($item) => $this->sortedKeys(value: $item), $value);
		if (array_is_list($value) === false) {
			ksort($value);
		}

		return $value;
	}//end sortedKeys()

	/**
	 * The fields of an update a caller who does not administer the view is not
	 * allowed to have sent. An owner or an administrator (mayAdministerAs()) may
	 * change everything and is not asked about here.
	 *
	 * Answering with the REFUSED FIELDS rather than a boolean is deliberate: a
	 * guard that only says no leaves the endpoint to guess what to say, and the
	 * message a member needs is which field was refused, not that something
	 * was.
	 *
	 * @param array<string, mixed> $update The fields being written.
	 * @param string $access The caller's resolved access.
	 *
	 * @return string[] The refused field names, empty when the update is allowed.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function refusedFields(array $update, string $access): array {
		if ($access !== self::ACCESS_WRITE) {
			// A read member and a stranger may change nothing at all. Every
			// field they sent is refused, which is what lets the endpoint
			// answer with a sentence rather than an empty 403.
			return array_keys($update);
		}

		$refused = [];
		foreach (array_keys($update) as $field) {
			if (in_array((string)$field, self::WRITABLE_BY_MEMBER, true) === false) {
				$refused[] = (string)$field;
			}
		}

		return $refused;
	}//end refusedFields()

	/**
	 * Findings for a share list being written.
	 *
	 * A group that does not exist is refused rather than stored: a share on a
	 * name nobody holds looks, in the grid, exactly like a share somebody has,
	 * and the view is then narrower than its own screen says. Sharing with a
	 * group the OWNER is not in is allowed, on purpose — an administrator
	 * setting up a department's view is not thereby a member of it.
	 *
	 * A share names a group or a user, never both. Without a user check no
	 * user is known, so every user share is refused: the fail-closed default.
	 *
	 * @param mixed             $sharedWith The declared share list.
	 * @param ShareTargetLookup $lookup     Answers whether a group id, and a user id, exists.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 * @spec openspec/changes/archive/2026-10-30-saved-view-user-shares/tasks.md#task-2
	 */
	public function validateShares(mixed $sharedWith, ShareTargetLookup $lookup): array {
		return (new ViewShareListValidator())->findings(
			sharedWith: $sharedWith,
			exists: [
				'group' => $lookup->groupExists,
				'user'  => $lookup->userExists ?? static fn (): bool => false,
			]
		);
	}//end validateShares()

	/**
	 * The groups a view is shared with, in any mode.
	 *
	 * @param array<string, mixed> $view The view.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function shareGroups(array $view): array {
		return array_values(array_unique(array_column($this->sharesOf(view: $view), 'group')));
	}//end shareGroups()

	/**
	 * The share list of a view, normalised and with the unusable entries gone.
	 *
	 * @param array<string, mixed> $view The view.
	 *
	 * @return array<int, array{group?: string, user?: string, mode: string}> The shares.
	 */
	private function sharesOf(array $view): array {
		$shares = [];
		foreach (self::storedShares(raw: ($view['sharedWith'] ?? null)) as $share) {
			$normalised = self::readableShare(share: $share);
			if ($normalised !== null) {
				$shares[] = $normalised;
			}
		}

		return $shares;
	}//end sharesOf()

	/**
	 * The stored share list as a list, decoded when it is raw JSON; empty when it is neither.
	 *
	 * @param mixed $raw The stored `sharedWith` value.
	 *
	 * @return array<int|string, mixed> The entries, unchecked.
	 */
	private static function storedShares(mixed $raw): array {
		if (is_string($raw) === true) {
			// The column is TEXT and some read paths hand back the raw JSON.
			// Decoding here rather than at every call site is what keeps the
			// difference from becoming "this view is shared with nobody".
			$decoded = json_decode($raw, true);
			$raw = [];
			if (is_array($decoded) === true) {
				$raw = $decoded;
			}
		}

		if (is_array($raw) === false) {
			return [];
		}

		return $raw;
	}//end storedShares()

	/**
	 * One share entry, trimmed, or null when it grants nothing.
	 *
	 * @param mixed $share One entry of the share list.
	 *
	 * @return array{group?: string, user?: string, mode: string}|null The share.
	 */
	private static function readableShare(mixed $share): ?array {
		if (is_array($share) === false) {
			return null;
		}

		$group = self::shareField(share: $share, field: 'group');
		$user  = self::shareField(share: $share, field: 'user');
		$mode  = self::shareField(share: $share, field: 'mode');
		if (self::grantsSomething(target: ['group' => $group, 'user' => $user], mode: $mode) === false) {
			return null;
		}

		if ($user !== '') {
			return ['user' => $user, 'mode' => $mode];
		}

		return ['group' => $group, 'mode' => $mode];
	}//end readableShare()

	/**
	 * One field of a share entry, trimmed; empty when it is missing.
	 *
	 * @param array<array-key, mixed> $share The share entry.
	 * @param string                  $field The field.
	 *
	 * @return string
	 */
	private static function shareField(array $share, string $field): string {
		return trim((string)($share[$field] ?? ''));
	}//end shareField()

	/**
	 * Whether a share names exactly one target and a mode this resolver knows.
	 *
	 * An unreadable share grants NOTHING: one naming both a user and a group,
	 * or neither, or a mode this resolver does not know. An unknown mode is
	 * not "probably read": that is the direction that admits somebody on a typo.
	 *
	 * @param array{group: string, user: string} $target The trimmed group and user.
	 * @param string                             $mode   The trimmed mode.
	 *
	 * @return bool
	 */
	private static function grantsSomething(array $target, string $mode): bool {
		return ($target['group'] === '') !== ($target['user'] === '') && in_array($mode, self::MODES, true) === true;
	}//end grantsSomething()
}//end class
