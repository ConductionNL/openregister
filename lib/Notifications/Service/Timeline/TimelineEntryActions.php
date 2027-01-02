<?php

/**
 * TimelineEntryActions: what a reader does with an existing timeline entry.
 *
 * Read it, list an object's entries, read its raw source, pin it, close its
 * follow-up and withdraw it. Split out of TimelineEntryService (openregister#16979),
 * which keeps writing and syncing the record and delegates these methods here.
 * Like the service, every method takes the ObjectEntity the caller already
 * resolved, so RBAC, multitenancy and the published predicate stay with the read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Notifications\Service\Timeline
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Read, list, pin, close and withdraw a timeline entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Timeline
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TimelineEntryActions {
	use OptionalPayloadString;

	/**
	 * The audit action of a withdrawal.
	 */
	public const WITHDRAW_AUDIT_ACTION = 'timeline.entry.withdrawn';

	/**
	 * Constructor.
	 *
	 * @param TimelineEntryRecords               $records    The record store, kind registry and language detector.
	 * @param TimelineVisibilityServiceInterface $visibility Normalises the flag and decides who may set it.
	 * @param TimelineEntryGuards                $guards     The audience (the caller and the groups) and the closure check.
	 * @param LoggerInterface                    $logger     Logger for the fail-open paths.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimelineEntryRecords $records,
		private readonly TimelineVisibilityServiceInterface $visibility,
		private readonly TimelineEntryGuards $guards,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One object's timeline, pinned first.
	 *
	 * @param ObjectEntity $object The object.
	 * @param ListQuery    $query  The page (limit and offset) and the `visibility` filter: the effective
	 *                             filter, or absent for the unfiltered view.
	 *
	 * @return array<int, TimelineEntry> The entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function listForObject(ObjectEntity $object, ListQuery $query = new ListQuery(limit: 50)): array {
		return $this->records->entryMapper->findForObject(
			objectUuid: (string)$object->getUuid(),
			page: $query,
			readerGroups: $this->guards->audience->readerGroups()
		);
	}//end listForObject()

	/**
	 * Refuse a withdrawal before anything is written: the caller must manage the
	 * object and give a reason. A request that changes more than the withdrawal
	 * checks this first, so a refused withdrawal leaves the entry untouched.
	 *
	 * @param ObjectEntity $object The object the entry hangs on.
	 * @param string       $reason Why it is withdrawn.
	 *
	 * @return string The reason, trimmed.
	 *
	 * @throws TimelinePermissionException When the caller may not manage the object.
	 * @throws TimelineValidationException When no reason is given.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function assertMayWithdraw(ObjectEntity $object, string $reason): string {
		if ($this->visibility->mayManage(object: $object) === false) {
			throw new TimelinePermissionException('You do not have permission to withdraw entries on this object');
		}

		$reason = trim($reason);
		if ($reason === '') {
			throw new TimelineValidationException(['withdrawn.reason' => 'A withdrawal needs a reason']);
		}

		return $reason;
	}//end assertMayWithdraw()

	/**
	 * Withdraw an entry: it leaves the working timeline and stays in the record,
	 * with who withdrew it, when and why (D-C29-4).
	 *
	 * A withdrawal is a fact about the record, so it is not undone and a second
	 * withdrawal answers the entry unchanged. It is written on the object's audit
	 * trail.
	 *
	 * @param ObjectEntity  $object The object the entry hangs on.
	 * @param TimelineEntry $entry  The entry.
	 * @param string        $reason Why it is withdrawn.
	 *
	 * @return TimelineEntry The written record.
	 *
	 * @throws TimelinePermissionException When the caller may not manage the object.
	 * @throws TimelineValidationException When no reason is given.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function withdraw(ObjectEntity $object, TimelineEntry $entry, string $reason): TimelineEntry {
		$reason = $this->assertMayWithdraw(object: $object, reason: $reason);

		if ($entry->getWithdrawnAt() !== null) {
			return $entry;
		}

		$entry->setWithdrawnBy($this->callerUid());
		$entry->setWithdrawnAt(new DateTime());
		$entry->setWithdrawnReason($reason);
		$entry->setUpdated(new DateTime());
		$written = $this->records->entryMapper->update($entry);
		$this->auditWithdrawal(object: $object, entry: $written);

		return $written;
	}//end withdraw()

	/**
	 * Write the withdrawal on the object's audit trail; a failure is logged, never thrown.
	 *
	 * @param ObjectEntity  $object The object.
	 * @param TimelineEntry $entry  The withdrawn entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	private function auditWithdrawal(ObjectEntity $object, TimelineEntry $entry): void {
		$this->visibility->auditTimelineEvent(
			event: new ObjectAuditEntry(
				object: $object,
				action: self::WITHDRAW_AUDIT_ACTION,
				context: ['entry' => $entry->getUuid()] + ($entry->withdrawal() ?? [])
			)
		);
	}//end auditWithdrawal()

	/**
	 * One entry by its stable id, scoped to the object it must hang on.
	 *
	 * The object is passed and checked rather than trusted from the entry: an
	 * entry id addressed through another object's url would otherwise read
	 * that entry under the other object's access.
	 *
	 * @param ObjectEntity $object    The object the caller addressed.
	 * @param string       $entryUuid The entry id.
	 *
	 * @return TimelineEntry|null The entry, or null when it is not on this object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function get(ObjectEntity $object, string $entryUuid): ?TimelineEntry {
		$entry = $this->records->entryMapper->findByUuid(uuid: $entryUuid);
		if ($entry === null || $entry->getObjectUuid() !== (string)$object->getUuid()) {
			return null;
		}

		// An entry for named groups does not exist for a reader outside them (404, not 403).
		if ($this->guards->audience->mayRead(entry: $entry) === false) {
			return null;
		}

		return $entry;
	}//end get()

	/**
	 * Pin an entry, or take the pin off.
	 *
	 * The pin is on the record, not per reader (D-4): the colleague who needs
	 * the four entries out of three hundred is not the person who knows which
	 * four. Setting it is therefore an act on the object, authorised the same
	 * way moving a note across the counter is.
	 *
	 * @param ObjectEntity $object The object the entry hangs on.
	 * @param EntryPin     $pin    The entry and the pin asked for.
	 *
	 * @return TimelineEntry The written record.
	 *
	 * @throws TimelinePermissionException When the caller may not pin on this object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function pin(ObjectEntity $object, EntryPin $pin): TimelineEntry {
		if ($this->visibility->mayManage(object: $object) === false) {
			throw new TimelinePermissionException('You do not have permission to pin entries on this object');
		}

		$entry = $pin->entry;
		$entry->setPinned($pin->pinned);
		$entry->setPinnedBy(null);
		$entry->setPinnedAt(null);
		if ($pin->pinned === true) {
			$entry->setPinnedBy($this->callerUid());
			$entry->setPinnedAt(new DateTime());
		}

		$entry->setUpdated(new DateTime());

		return $this->records->entryMapper->update($entry);
	}//end pin()

	/**
	 * Close a follow-up, naming who closed it and when.
	 *
	 * A callback that has not happened is a property of the request, not of
	 * the case (D-3). An entry whose kind declares no follow-up has nothing to
	 * close, and saying so is better than silently writing a state nothing
	 * will ever read.
	 *
	 * @param ObjectEntity  $entryObject The object the entry hangs on.
	 * @param TimelineEntry $entry       The entry.
	 *
	 * @return TimelineEntry The written record.
	 *
	 * @throws TimelinePermissionException When the caller may not close follow-ups here.
	 * @throws TimelineValidationException When the entry carries no follow-up.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function closeFollowUp(ObjectEntity $entryObject, TimelineEntry $entry): TimelineEntry {
		if ($this->visibility->mayManage(object: $entryObject) === false) {
			throw new TimelinePermissionException('You do not have permission to close follow-ups on this object');
		}

		if ($entry->getFollowUp() === null) {
			throw new TimelineValidationException(['followUp' => 'This entry carries no follow-up']);
		}

		$entry->setFollowUp(TimelineEntry::FOLLOW_UP_DONE);
		$entry->setClosedBy($this->callerUid());
		$entry->setClosedAt(new DateTime());
		$entry->setUpdated(new DateTime());

		return $this->records->entryMapper->update($entry);
	}//end closeFollowUp()

	/**
	 * The raw inbound message and its headers.
	 *
	 * A rendered message cannot prove when it arrived; the headers can (D-5).
	 * The access this needs is the access to the ENTRY, which the caller has
	 * already established by resolving the object and by the entry belonging
	 * to it: there is no second, weaker door onto the source.
	 *
	 * @param TimelineEntry $entry The entry.
	 *
	 * @return array{source: string|null, headers: array<string,mixed>} The stored source.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function sourceFor(TimelineEntry $entry): array {
		return [
			'source' => $entry->getRawSource(),
			'headers' => ($entry->getRawHeaders() ?? []),
		];
	}//end sourceFor()

	/**
	 * The caller's uid, or null for a system write.
	 *
	 * @return string|null The uid.
	 */
	private function callerUid(): ?string {
		return $this->guards->audience->readerUid();
	}//end callerUid()
}//end class
