<?php

/**
 * OpenRegister StateFieldAudience
 *
 * Who is asking for a state's field rules: the `groups` clause of a rule entry
 * is tested against the caller, and the resolver's memo is keyed by the caller.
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
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The caller a state field rule is resolved for.
 *
 * An entry without `groups` applies to everyone, which is the declared
 * contract and the reason a case type can freeze a field for the whole
 * organisation in one line.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
class StateFieldAudience {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The session naming the user a rule is resolved for.
	 * @param IGroupManager $groupManager The group memberships a `groups` clause is tested against.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * A stable key for the current user and their group membership.
	 *
	 * @return string The key, `@anonymous` without a signed-in user.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function key(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '@anonymous';
		}

		$groups = $this->groupManager->getUserGroupIds($user);
		sort($groups);
		return ($user->getUID() . ':' . implode(',', $groups));
	}//end key()

	/**
	 * The `user` key of a condition document: the caller's uid and groups.
	 *
	 * @return array{uid: string, groups: array<int, string>} The `user` key.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function user(): array {
		return ConditionUser::of(userSession: $this->userSession, groupManager: $this->groupManager);
	}//end user()

	/**
	 * Whether an entry's `groups` clause covers the current user.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return bool True when the entry applies.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function admits(array $entry): bool {
		$groups = self::entryGroups(entry: $entry);
		if ($groups === null) {
			return true;
		}

		$admitting = $this->admittingGroups();
		foreach ($groups as $group) {
			if (is_string($group) === true && in_array($group, $admitting, true) === true) {
				return true;
			}
		}

		return false;
	}//end admits()

	/**
	 * The scoping groups that admit the caller: `public` always, `authenticated` when signed in, and the caller's own groups.
	 *
	 * @return array<int, string>
	 */
	private function admittingGroups(): array {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return ['public'];
		}

		return array_merge(['public', 'authenticated'], $this->groupManager->getUserGroupIds($user));
	}//end admittingGroups()

	/**
	 * The groups an entry is scoped to, or null when it applies to everyone.
	 *
	 * A missing, empty or unreadable (non-list, non-string) `groups` scopes the entry to no one in particular.
	 *
	 * @param array<string, mixed> $entry The rule entry.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private static function entryGroups(array $entry): ?array {
		$groups = ($entry['groups'] ?? null);
		if (is_string($groups) === true) {
			$groups = [$groups];
		}

		if (is_array($groups) === false || $groups === []) {
			return null;
		}

		return $groups;
	}//end entryGroups()
}//end class
