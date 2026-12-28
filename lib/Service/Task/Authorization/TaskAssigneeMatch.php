<?php

/**
 * Whether a caller is a task's direct assignee.
 *
 * A task's `assignee` column holds a bare uid (every flow ever authored),
 * `user:<uid>` (what the principal picker writes) or `group:<id>` (a group
 * as the direct assignee, not a candidate pool). The inbox already counts
 * all three as "this caller" (TaskInboxCriteria::assigneeNames()); the
 * lifecycle guard compared the bare uid only, so a member of an assigned
 * group saw the task in their list and got 404 on it, and could not
 * complete it. This is the one reading both now share. Any other registered
 * type (a position, a function) is resolved by its resolver, as the run
 * guard does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task\Authorization;

use OCA\OpenRegister\Service\Flow\Principal\PrincipalReference;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistryInterface;

/**
 * Matches a stored assignee against a caller, fail-closed.
 *
 * `agent:` is deliberately not matched: an agent's task is not answerable
 * by a person, exactly as it is absent from a person's inbox.
 *
 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
 */
final class TaskAssigneeMatch {

	/**
	 * The prefix of a stored user reference.
	 */
	private const USER_PREFIX = 'user:';

	/**
	 * The prefix of a stored group reference.
	 */
	private const GROUP_PREFIX = 'group:';

	/**
	 * The one type never matched against a person.
	 */
	private const AGENT_TYPE = 'agent';

	/**
	 * Constructor.
	 *
	 * @param FailClosedGroups               $groups     The group backend, read fail-closed.
	 * @param PrincipalResolverRegistryInterface|null $principals Resolves other typed assignees; absent, they match nobody.
	 */
	public function __construct(
		private readonly FailClosedGroups $groups,
		private readonly ?PrincipalResolverRegistryInterface $principals = null,
	) {

	}//end __construct()

	/**
	 * Whether the caller is the stored assignee: the uid itself, `user:<uid>`, or a group they are in.
	 *
	 * @param string|null $assignee The task's stored assignee.
	 * @param string      $uid      The non-empty acting identity.
	 *
	 * @return boolean False for an empty assignee, another person, another group or an unreadable backend.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function matches(string|null $assignee, string $uid): bool {
		$assignee = trim((string)$assignee);
		if ($assignee === '' || $uid === '') {
			return false;
		}

		if ($assignee === $uid || $assignee === self::USER_PREFIX . $uid) {
			return true;
		}

		return $this->groupOrResolvedMatches(assignee: $assignee, uid: $uid);
	}//end matches()

	/**
	 * Whether a stored assignee that does not name the caller directly still reaches them:
	 * a `group:<gid>` they are in, or another registered type that resolves to them.
	 *
	 * @param string $assignee The trimmed, non-empty stored assignee.
	 * @param string $uid      The acting identity.
	 *
	 * @return boolean True when the group holds the caller or the type resolves to them.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	private function groupOrResolvedMatches(string $assignee, string $uid): bool {
		if (str_starts_with($assignee, self::GROUP_PREFIX) === true) {
			return $this->groups->isInGroup(uid: $uid, groupId: trim(substr($assignee, strlen(self::GROUP_PREFIX))));
		}

		return $this->resolvedMatches(assignee: $assignee, uid: $uid);
	}//end groupOrResolvedMatches()

	/**
	 * Whether another registered type (not `agent`) resolves to the caller right now.
	 *
	 * @param string $assignee The stored `type:id`.
	 * @param string $uid      The acting identity.
	 *
	 * @return boolean False without a registry, for an unregistered type or a bare uid.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PrincipalReference::from() is the value object's only public constructor.
	 */
	private function resolvedMatches(string $assignee, string $uid): bool {
		$parts = explode(':', $assignee, 2);
		$type  = $this->registeredType(parts: $parts);
		if ($type === null) {
			return false;
		}

		$reference = PrincipalReference::from(value: ['type' => $type, 'id' => $parts[1]]);
		if ($reference === null) {
			return false;
		}

		return in_array($uid, $this->principals->resolve(reference: $reference), true);
	}//end resolvedMatches()

	/**
	 * The type of a `type:id` assignee when the registry knows it and it is not `agent`.
	 *
	 * @param array<int, string> $parts The stored assignee split once on `:`.
	 *
	 * @return string|null The trimmed type, or null for a bare uid, `agent`, no registry or an unregistered type.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	private function registeredType(array $parts): string|null {
		$type = trim($parts[0]);
		if (count($parts) !== 2 || $type === self::AGENT_TYPE || $this->principals === null
			|| $this->principals->has(type: $type) === false
		) {
			return null;
		}

		return $type;
	}//end registeredType()
}//end class
