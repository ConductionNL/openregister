<?php

/**
 * The groups a timeline entry is for, and whether a reader is one of them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Notifications\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * An entry that names groups is read only by a member of one of them.
 *
 * Membership is the reader's own Nextcloud groups. Being an instance admin is
 * not membership: an entry for the custodians stays theirs (a whistleblower's
 * reveal, an HR note), and the admin group counts only when it is named. A
 * caller with no session (a listener, a job) reads no restricted entry
 * through a reader-facing path.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TimelineAudience implements AudienceGroupCheckInterface {

	/**
	 * The longest group id Nextcloud stores.
	 */
	private const MAX_GROUP_ID = 64;

	/**
	 * Constructor.
	 *
	 * @param IUserSession       $userSession The reader.
	 * @param IGroupManager|null $groups      The reader's groups; without it nobody is a member and no entry names groups.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The current reader's uid; null without a session (a listener, a job).
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function readerUid(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end readerUid()

	/**
	 * The current reader's group ids; none without a session.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function readerGroups(): array {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groups === null) {
			return [];
		}

		return array_values(array_map('strval', $this->groups->getUserGroupIds($user)));
	}//end readerGroups()

	/**
	 * Whether the current reader may read an entry.
	 *
	 * @param TimelineEntry $entry The entry.
	 *
	 * @return boolean True for an entry without groups, or a reader in one of its groups.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function mayRead(TimelineEntry $entry): bool {
		return $this->mayReadGroups(audience: $entry->audienceGroupList());
	}//end mayRead()

	/**
	 * Whether the current reader may read something restricted to these groups.
	 *
	 * The same rule for a timeline entry and for a note: no groups is
	 * everyone's, otherwise the reader must be in one of them (admin is not
	 * membership).
	 *
	 * @param array<int, string> $audience The groups named, empty for none.
	 *
	 * @return boolean True for no groups, or a reader in one of them.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function mayReadGroups(array $audience): bool {
		if ($audience === []) {
			return true;
		}

		return array_intersect($audience, $this->readerGroups()) !== [];
	}//end mayReadGroups()

	/**
	 * Whether the current reader is an administrator; false without a reader or a group manager.
	 *
	 * @return boolean True for an administrator.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-an-administrator-links-a-note-to-its-source-through-the-note-api-req-syn-008
	 */
	public function readerIsAdministrator(): bool {
		$user = $this->userSession->getUser();
		if ($user === null || $this->groups === null) {
			return false;
		}

		return $this->groups->isAdmin($user->getUID());
	}//end readerIsAdministrator()

	/**
	 * Whether this instance can restrict something to groups at all.
	 *
	 * @return boolean False without a group manager.
	 */
	public function canRestrict(): bool {
		return $this->groups !== null;
	}//end canRestrict()

	/**
	 * The groups a payload names, checked: a list of group ids, each a
	 * non-empty string Nextcloud could store, without repeats, in order.
	 *
	 * @param mixed $value The payload's `audienceGroups`, null when absent.
	 *
	 * @return array<int, string> The groups; empty when none were named.
	 *
	 * @throws TimelineValidationException When the value is not such a list.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function fromPayload(mixed $value): array {
		if ($value === null || $value === []) {
			return [];
		}

		if (is_array($value) === false || array_is_list($value) === false) {
			throw new TimelineValidationException(['audienceGroups' => 'audienceGroups must be a list of group ids']);
		}

		return self::groupIds(value: $value);
	}//end fromPayload()

	/**
	 * The trimmed group ids of a list, without repeats, in order.
	 *
	 * @param array<int, mixed> $value The listed groups.
	 *
	 * @return array<int, string> The groups.
	 *
	 * @throws TimelineValidationException When an entry is not a group id.
	 */
	private static function groupIds(array $value): array {
		$groups = [];
		foreach ($value as $group) {
			$groups[] = self::groupIdOf(value: $group);
		}

		return array_values(array_unique($groups));
	}//end groupIds()

	/**
	 * One audience group id, trimmed.
	 *
	 * @param mixed $value One entry of the payload's list.
	 *
	 * @return string The group id.
	 *
	 * @throws TimelineValidationException When the entry is not a group id.
	 */
	private static function groupIdOf(mixed $value): string {
		if (self::isGroupId(value: $value) === false) {
			throw new TimelineValidationException(['audienceGroups' => 'Every audience group must be a group id']);
		}

		return trim($value);
	}//end groupIdOf()

	/**
	 * Name the groups a payload asks for on an entry, refusing them on a public entry.
	 *
	 * An entry that names groups is internal by definition: asking for it to be
	 * public as well is a contradiction, refused rather than resolved.
	 *
	 * @param TimelineEntry $entry  The entry, its visibility already written.
	 * @param mixed         $value  The payload's `audienceGroups`.
	 * @param string        $public The visibility value that means public.
	 *
	 * @return void
	 *
	 * @throws TimelineValidationException When the groups are malformed or named on a public entry.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function writeOnto(TimelineEntry $entry, mixed $value, string $public): void {
		$groups = $this->fromPayload(value: $value);
		if ($groups !== [] && $entry->getVisibility() === $public) {
			throw new TimelineValidationException(['audienceGroups' => 'An entry for named groups is internal and cannot be public']);
		}

		$entry->setAudienceGroupList($groups);
	}//end writeOnto()

	/**
	 * Write the groups a payload names onto a new entry; without the group
	 * manager it refuses any rather than store an entry that names groups
	 * nobody could be found a member of.
	 *
	 * @param TimelineEntry       $entry The entry, its visibility already written.
	 * @param array<string,mixed> $data  The payload.
	 *
	 * @return void
	 *
	 * @throws TimelineValidationException When the groups are malformed, named on a public entry, or cannot be kept.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function writeRequested(TimelineEntry $entry, array $data): void {
		$requested = ($data['audienceGroups'] ?? []);
		if ($requested === []) {
			return;
		}

		if ($this->groups === null) {
			throw new TimelineValidationException(['audienceGroups' => 'This instance cannot restrict an entry to groups']);
		}

		$this->writeOnto(entry: $entry, value: $requested, public: TimelineVisibilityServiceInterface::PUBLIC_ENTRY);
	}//end writeRequested()

	/**
	 * Whether a value is a group id Nextcloud could store and an entry can keep.
	 *
	 * @param mixed $value The value.
	 *
	 * @return boolean True for a non-empty string of at most 64 characters without a comma.
	 */
	private static function isGroupId(mixed $value): bool {
		return is_string($value) === true && trim($value) !== ''
			&& strlen($value) <= self::MAX_GROUP_ID && str_contains($value, ',') === false;
	}//end isGroupId()
}//end class
