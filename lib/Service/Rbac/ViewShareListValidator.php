<?php

/**
 * What is wrong with a share list about to be written on a saved view.
 *
 * A share names a group or a user, never both, in `read` or `write` mode. A
 * target that does not exist is refused rather than stored: a share on a name
 * nobody holds looks, in the grid, exactly like a share somebody has, and the
 * view is then narrower than its own screen says.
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
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-can-be-shared-with-users-in-read-or-write-mode
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Validates a `sharedWith` list of `{group, mode}` and `{user, mode}` entries.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-can-be-shared-with-users-in-read-or-write-mode
 */
class ViewShareListValidator {

	/**
	 * The findings for a whole list.
	 *
	 * @param mixed                   $sharedWith The declared share list.
	 * @param array<string, callable> $exists     Per kind (`group`, `user`), whether an id exists.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the list may be stored.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-can-be-shared-with-users-in-read-or-write-mode
	 */
	public function findings(mixed $sharedWith, array $exists): array {
		if ($sharedWith === null || $sharedWith === []) {
			return [];
		}

		if (is_array($sharedWith) === false) {
			return [['code' => 'share.not-a-list', 'message' => 'sharedWith must be a list of shares.']];
		}

		return $this->listFindings(sharedWith: $sharedWith, exists: $exists);
	}//end findings()

	/**
	 * The findings of a share list, share by share.
	 *
	 * @param array<int|string, mixed> $sharedWith The declared share list.
	 * @param array<string, callable>  $exists     Per kind (`group`, `user`), whether an id exists.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the list may be stored.
	 */
	private function listFindings(array $sharedWith, array $exists): array {
		// `$seen` carries across the list: two shares with one target is an
		// authoring mistake whose winner depends on storage order.
		$findings = [];
		$seen = [];
		foreach ($sharedWith as $index => $share) {
			$target = $this->targetOf(share: $share, index: (string)$index);
			if (isset($target['finding']) === true) {
				$findings[] = $target['finding'];
				continue;
			}

			$findings = array_merge($findings, $this->shareFindings(share: $share, target: $target, seen: $seen, exists: $exists));
			$seen[$target['kind'].':'.$target['id']] = true;
		}

		return $findings;
	}//end listFindings()

	/**
	 * The findings of one share that names a usable target.
	 *
	 * @param array<string, mixed>            $share  The declared share.
	 * @param array{kind: string, id: string} $target Who the share names.
	 * @param array<string, true>             $seen   Targets already shared with.
	 * @param array<string, callable>         $exists Per kind, whether an id exists.
	 *
	 * @return array<int, array{code: string, message: string}> The findings; empty when the share may be stored.
	 */
	private function shareFindings(array $share, array $target, array $seen, array $exists): array {
		return array_merge(
			self::modeFindings(share: $share, id: $target['id']),
			self::duplicateFindings(target: $target, seen: $seen),
			self::existenceFindings(target: $target, exists: $exists)
		);
	}//end shareFindings()

	/**
	 * The finding for a share whose mode is neither read nor write.
	 *
	 * @param array<string, mixed> $share The declared share.
	 * @param string               $id    Who it names.
	 *
	 * @return array<int, array{code: string, message: string}> The finding, or none.
	 */
	private static function modeFindings(array $share, string $id): array {
		$mode = trim((string)($share['mode'] ?? ''));
		if (in_array($mode, ViewShareResolver::MODES, true) === true) {
			return [];
		}

		return [['code' => 'share.bad-mode', 'message' => 'Share with "'.$id.'" must be read or write, not "'.$mode.'".']];
	}//end modeFindings()

	/**
	 * The finding for a target an earlier share of the list already names.
	 *
	 * @param array{kind: string, id: string} $target Who the share names.
	 * @param array<string, true>             $seen   Targets already shared with.
	 *
	 * @return array<int, array{code: string, message: string}> The finding, or none.
	 */
	private static function duplicateFindings(array $target, array $seen): array {
		[$kind, $id] = [$target['kind'], $target['id']];
		if (isset($seen[$kind.':'.$id]) === false) {
			return [];
		}

		return [['code' => 'share.duplicate-'.$kind, 'message' => 'The '.$kind.' "'.$id.'" is shared with twice.']];
	}//end duplicateFindings()

	/**
	 * The finding for a target that does not exist.
	 *
	 * @param array{kind: string, id: string} $target Who the share names.
	 * @param array<string, callable>         $exists Per kind, whether an id exists.
	 *
	 * @return array<int, array{code: string, message: string}> The finding, or none.
	 */
	private static function existenceFindings(array $target, array $exists): array {
		[$kind, $id] = [$target['kind'], $target['id']];
		if ($exists[$kind]($id) === true) {
			return [];
		}

		return [['code' => 'share.unknown-'.$kind, 'message' => 'The '.$kind.' "'.$id.'" does not exist.']];
	}//end existenceFindings()

	/**
	 * Who one share names, or the finding that says it names nobody usable.
	 *
	 * @param mixed  $share The declared share.
	 * @param string $index Which share it is.
	 *
	 * @return array{kind?: string, id?: string, finding?: array{code: string, message: string}}
	 */
	private function targetOf(mixed $share, string $index): array {
		if (is_array($share) === false) {
			return ['finding' => ['code' => 'share.not-an-object', 'message' => 'Share '.$index.' is not an object.']];
		}

		return $this->namedTarget(
			user: trim((string)($share['user'] ?? '')),
			group: trim((string)($share['group'] ?? '')),
			index: $index
		);
	}//end targetOf()

	/**
	 * The one user or group a share names, or the finding that it names both or neither.
	 *
	 * @param string $user  The trimmed user id, or ''.
	 * @param string $group The trimmed group id, or ''.
	 * @param string $index Which share it is.
	 *
	 * @return array{kind?: string, id?: string, finding?: array{code: string, message: string}}
	 */
	private function namedTarget(string $user, string $group, string $index): array {
		if ($group !== '' && $user !== '') {
			return ['finding' => ['code' => 'share.user-and-group', 'message' => 'Share '.$index.' names both a user and a group.']];
		}

		if ($user !== '') {
			return ['kind' => 'user', 'id' => $user];
		}

		if ($group !== '') {
			return ['kind' => 'group', 'id' => $group];
		}

		return ['finding' => ['code' => 'share.no-group', 'message' => 'Share '.$index.' names no user or group.']];
	}//end namedTarget()
}//end class
