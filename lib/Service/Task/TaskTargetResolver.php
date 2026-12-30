<?php

/**
 * Where a standalone object task goes and who it is for.
 *
 * A create request may name an `assignee` (uid; default the caller) and a
 * `calendarId` (a task list). The list must be one the caller may write AND
 * belong to the assignee or to the caller: a list of the assignee shared
 * with the caller with write access, or one of the caller's own lists
 * (Ruben's decision 3, 4 Dec 2026). Any other list is refused before
 * anything is written. Without a list, the task goes into the assignee's
 * first list the caller may write, else into the caller's first own list,
 * with the assignee still recorded on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\TaskListAccessDeniedException;
use OCP\IUserManager;

/**
 * Resolves the calendar and the assignment of a new standalone object task.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TaskTargetResolver {

	/**
	 * Constructor.
	 *
	 * @param TaskListDirectory    $lists       The lists a caller may write.
	 * @param VtodoCalendarLocator $locator     A user's first VTODO calendar (the unchanged default).
	 * @param IUserManager|null    $userManager Names and mail addresses; without it no assignee other than the caller is accepted.
	 */
	public function __construct(
		private readonly TaskListDirectory $lists,
		private readonly VtodoCalendarLocator $locator,
		private readonly ?IUserManager $userManager = null,
	) {

	}//end __construct()

	/**
	 * The calendar id and the assignment for a create request of `$caller`.
	 *
	 * @param string $caller The signed-in user.
	 * @param array  $data   The create payload; reads `assignee` and `calendarId`.
	 *
	 * A request that names no assignee gets no assignment (null): the VTODO is
	 * then written exactly as before the assignee existed.
	 *
	 * @return array{calendarId: int, assignment: ObjectTaskAssignment|null} The target.
	 *
	 * @throws InvalidArgumentException When the assignee is not a known user.
	 * @throws TaskListAccessDeniedException When the named list is not one the caller may write for this assignee.
	 * @throws \OCA\OpenRegister\Exception\NoVtodoCalendarException When no list is named and the caller has none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function resolve(string $caller, array $data): array {
		$named      = trim((string)($data['assignee'] ?? ''));
		$assignment = $this->assignment(caller: $caller, named: $named);
		$assignee   = $caller;
		if ($named !== '') {
			$assignee = $named;
		}

		$requested = trim((string)($data['calendarId'] ?? ''));
		if ($requested !== '') {
			$lists = $this->candidateLists(caller: $caller, assignee: $assignee);
			return ['calendarId' => $this->allowedList(lists: $lists, requested: $requested), 'assignment' => $assignment];
		}

		return ['calendarId' => $this->defaultList(caller: $caller, assignee: $assignee), 'assignment' => $assignment];
	}//end resolve()

	/**
	 * The assignment for a named assignee, organised by the caller; null when no assignee is named.
	 *
	 * @param string $caller The signed-in user.
	 * @param string $named  The named assignee's uid, trimmed; empty when none.
	 *
	 * @return ObjectTaskAssignment|null The assignment.
	 *
	 * @throws InvalidArgumentException When the assignee is not a known user.
	 */
	private function assignment(string $caller, string $named): ?ObjectTaskAssignment {
		if ($named === '') {
			return null;
		}

		return new ObjectTaskAssignment(
			assignee: $this->party(uid: $named, caller: $caller),
			organizer: $this->party(uid: $caller, caller: $caller)
		);
	}//end assignment()

	/**
	 * The requested list's id, when it is one of the lists the caller may write for this assignee.
	 *
	 * @param list<array<string, mixed>> $lists     The lists a task for this assignee may go into.
	 * @param string                     $requested The requested calendar id.
	 *
	 * @return int The calendar id.
	 *
	 * @throws TaskListAccessDeniedException When it is not.
	 */
	private function allowedList(array $lists, string $requested): int {
		foreach ($lists as $list) {
			if ((string)$list['id'] === $requested) {
				return $list['id'];
			}
		}

		throw new TaskListAccessDeniedException(message: 'You may not add a task to this task list.');
	}//end allowedList()

	/**
	 * The lists a task for this assignee may go into: the assignee's writable ones, then the caller's own.
	 *
	 * @param string $caller   The signed-in user.
	 * @param string $assignee The assignee's uid.
	 *
	 * @return list<array{id: int, uri: string, displayName: string, color: string|null, owner: string, shared: bool}> The lists.
	 */
	private function candidateLists(string $caller, string $assignee): array {
		$own = $this->lists->writableLists(caller: $caller, owner: $caller);
		if ($assignee === $caller) {
			return $own;
		}

		return [...$this->lists->writableLists(caller: $caller, owner: $assignee), ...$own];
	}//end candidateLists()

	/**
	 * The list a task goes into when none is named.
	 *
	 * For the caller's own task this is what it always was (the caller's first
	 * VTODO calendar); for another assignee, their first list the caller may
	 * write, else the caller's own first list.
	 *
	 * @param string $caller   The signed-in user.
	 * @param string $assignee The assignee's uid.
	 *
	 * @return int The calendar id.
	 *
	 * @throws \OCA\OpenRegister\Exception\NoVtodoCalendarException When the caller has no list.
	 */
	private function defaultList(string $caller, string $assignee): int {
		if ($assignee !== $caller) {
			$theirs = $this->lists->writableLists(caller: $caller, owner: $assignee);
			if ($theirs !== []) {
				return $theirs[0]['id'];
			}
		}

		return $this->locator->forUser(uid: $caller)['id'];
	}//end defaultList()

	/**
	 * One person on the task, with name and mail when the user manager knows them.
	 *
	 * @param string $uid    The uid.
	 * @param string $caller The signed-in user (always accepted, even without a user manager).
	 *
	 * @return TaskParty The person.
	 *
	 * @throws InvalidArgumentException When `$uid` is another user nobody knows.
	 */
	private function party(string $uid, string $caller): TaskParty {
		$user = $this->userManager?->get($uid);
		if ($user === null) {
			if ($uid !== $caller) {
				throw new InvalidArgumentException('Unknown assignee: ' . $uid);
			}

			return new TaskParty(uid: $uid);
		}

		return new TaskParty(uid: $uid, name: (string)$user->getDisplayName(), mail: (string)($user->getEMailAddress() ?? ''));
	}//end party()
}//end class
