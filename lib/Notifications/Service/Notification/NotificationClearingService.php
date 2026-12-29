<?php

/**
 * The bell empties because the work was done.
 *
 * A bell that only empties by being read is a bell people stop looking at: the
 * caseworker opens the case, does the thing the alert asked for, and the alert
 * is still sitting there afterwards waiting to be dismissed by hand. Nothing
 * else in the corpus clears an alert by the work being done; dimpact-zac does,
 * and this is that.
 *
 * ONE WRITER. Every path that marks a dispatched notice read comes through here:
 * opening an object, opening a sub-resource, marking a thread, and the archive
 * of a notice whose subject has been deleted. Keeping them in one class is what
 * stops "read" meaning one thing to the object page and another to the bell.
 *
 * ARCHIVING IS NOT READING, and the two are never collapsed. A notice whose
 * subject is gone is archived: nobody read it, and nobody can, because the thing
 * it points at no longer exists. Marking it read would be a claim about a person.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use DateTime;
use OCA\OpenRegister\Notifications\Db\NotificationHistory;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Notifications\Db\RecipientNotice;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Notifications\Service\PrincipalDirectory;

/**
 * Clears, snoozes and archives a user's own notices.
 */
class NotificationClearingService implements NotificationClearingServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param NotificationHistoryMapper $mapper The dispatched notices.
	 * @param PrincipalDirectory $principals Resolves the calling user.
	 * @param LoggerInterface $logger Logger.
	 * @param INotificationManager|null $bell The Nextcloud notifications the in-app channel wrote.
	 */
	public function __construct(
		private readonly NotificationHistoryMapper $mapper,
		private readonly PrincipalDirectory $principals,
		private readonly LoggerInterface $logger,
		private readonly ?INotificationManager $bell = null,
	) {
	}//end __construct()

	/**
	 * Opening an object clears every notice this user holds about it.
	 *
	 * Best-effort by design: a failure here must never take out the object read
	 * that triggered it. The cost of the failure is a notice that stays in the
	 * bell, which the user can still clear by hand.
	 *
	 * @param string $objectUuid The object that was opened.
	 * @param string|null $userId The reader, or null for the caller.
	 *
	 * @return integer How many notices were cleared.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	#[\Override]
	public function clearForObject(string $objectUuid, ?string $userId = null): int {
		$cleared = $this->clear(subject: new NoticeSubject(objectUuid: $objectUuid, subjectId: null), userId: $userId);
		$this->dismissInApp(objectUuid: $objectUuid, userId: $userId);

		return $cleared;

	}//end clearForObject()

	/**
	 * Take this user's in-app notifications about the object out of the bell.
	 *
	 * The nc-notification channel writes a Nextcloud notification keyed on
	 * (openregister, object, uuid) beside the history row. Marking the row
	 * read left that notification in the header bell, so the user still had
	 * to dismiss by hand what opening the object had already settled. Only the
	 * whole-object path dismisses: the in-app notification carries the object,
	 * not the sub-resource, so opening one panel must not take out a notice
	 * about another. Best-effort, as clearing is.
	 *
	 * @param string      $objectUuid The object that was opened.
	 * @param string|null $userId     The reader, or null for the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	private function dismissInApp(string $objectUuid, ?string $userId): void {
		$uid = $this->reader(userId: $userId);
		if ($this->bell === null || $objectUuid === '' || $uid === null) {
			return;
		}

		$this->markBellProcessed(uid: $uid, objectUuid: $objectUuid);

	}//end dismissInApp()

	/**
	 * Marks the reader's in-app notification about an object processed, best-effort.
	 *
	 * @param string $uid        The reader.
	 * @param string $objectUuid The object that was opened.
	 *
	 * @return void
	 */
	private function markBellProcessed(string $uid, string $objectUuid): void {
		$bell = $this->bell;
		if ($bell === null) {
			return;
		}

		try {
			$notification = $bell->createNotification();
			$notification->setApp('openregister')->setUser($uid)->setObject('object', $objectUuid);
			$bell->markProcessed($notification);
		} catch (\Throwable $e) {
			$this->logFailure(what: 'dismissing the in-app notice failed for '.$objectUuid, error: $e);
		}
	}//end markBellProcessed()

	/**
	 * Opening a sub-resource clears the notices about that sub-resource only.
	 *
	 * Narrower than `clearForObject()` on purpose: opening the documents tab
	 * says nothing about the messages nobody has read.
	 *
	 * The notices cleared are the caller's own.
	 *
	 * @param string $objectUuid The object the sub-resource hangs off.
	 * @param string $subjectId  The sub-resource's own id.
	 *
	 * @return integer How many notices were cleared.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	#[\Override]
	public function clearForSubResource(string $objectUuid, string $subjectId): int {
		if ($subjectId === '') {
			return 0;
		}

		return $this->clear(subject: new NoticeSubject(objectUuid: $objectUuid, subjectId: $subjectId), userId: null);

	}//end clearForSubResource()

	/**
	 * Mark a whole thread read: every notice this user holds about one subject.
	 *
	 * The same statement as opening the work, reached from the bell instead.
	 * They are deliberately the same write, so a thread marked read from the
	 * bell and a thread cleared by opening the case leave the same state.
	 *
	 * @param string $objectUuid The object the thread is about.
	 * @param string|null $subjectId The sub-resource, when the thread is narrower.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return integer How many notices were cleared.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function markThreadRead(string $objectUuid, ?string $subjectId = null): int {
		$uid = $this->requireCaller();

		return $this->mapper->markReadForSubject(
			recipient: $uid,
			objectUuid: $objectUuid,
			subjectId: $subjectId
		);

	}//end markThreadRead()

	/**
	 * Snooze one of the caller's own notices until a moment.
	 *
	 * @param int $id The notice's id.
	 * @param DateTime $until When it returns to the unread list.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous or the notice is not theirs.
	 *
	 * @return NotificationHistory The notice as it now stands.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function snooze(int $id, DateTime $until): NotificationHistory {
		$uid = $this->requireCaller();
		$this->requireOwn(id: $id, userId: $uid);

		$this->mapper->snooze(notice: new RecipientNotice(id: $id, recipient: $uid), until: $until);

		return $this->requireOwn(id: $id, userId: $uid);

	}//end snooze()

	/**
	 * Archive one of the caller's own notices, without reading it.
	 *
	 * @param int $id The notice's id.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous or the notice is not theirs.
	 *
	 * @return NotificationHistory The notice as it now stands, read state untouched.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-may-be-snoozed-or-archived-and-the-list-has-an-axis-req-ors-004
	 */
	public function archive(int $id): NotificationHistory {
		$uid = $this->requireCaller();
		$this->requireOwn(id: $id, userId: $uid);

		$this->mapper->archive(notice: new RecipientNotice(id: $id, recipient: $uid));

		return $this->requireOwn(id: $id, userId: $uid);

	}//end archive()

	/**
	 * Archive every notice about an object that has been deleted.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many notices were archived.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-is-cleared-by-opening-what-it-was-about-req-ors-003
	 */
	#[\Override]
	public function archiveOrphaned(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		try {
			return $this->mapper->archiveByObject(objectUuid: $objectUuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationClearingService] orphan archive failed for %s: %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}

	}//end archiveOrphaned()

	/**
	 * The shared body of the two clear paths.
	 *
	 * @param NoticeSubject $subject The object that was opened, and the sub-resource when one was.
	 * @param string|null   $userId  The reader, or null for the caller.
	 *
	 * @return integer How many notices were cleared.
	 */
	private function clear(NoticeSubject $subject, ?string $userId): int {
		$uid = $this->reader(userId: $userId);
		if ($subject->objectUuid === '' || $uid === null) {
			return 0;
		}

		try {
			return $this->mapper->markReadForSubject(recipient: $uid, objectUuid: $subject->objectUuid, subjectId: $subject->subjectId);
		} catch (\Throwable $e) {
			$this->logFailure(what: 'clearing failed for '.$subject->objectUuid, error: $e);
			return 0;
		}

	}//end clear()

	/**
	 * Log a best-effort step that failed, at warning level, with the error's message.
	 *
	 * @param string     $what  What failed, and for which object.
	 * @param \Throwable $error The error.
	 *
	 * @return void
	 */
	private function logFailure(string $what, \Throwable $error): void {
		$this->logger->warning(sprintf('[NotificationClearingService] %s: %s', $what, $error->getMessage()));
	}//end logFailure()

	/**
	 * The reader: the given uid, or the caller's.
	 *
	 * @param string|null $userId The reader, or null for the caller.
	 *
	 * @return string|null The uid, or null when there is no reader.
	 */
	private function reader(?string $userId): ?string {
		$uid = ($userId ?? $this->principals->userSession->getUser()?->getUID());
		if ($uid === null || $uid === '') {
			return null;
		}

		return $uid;
	}//end reader()

	/**
	 * One of the caller's own notices, or a refusal.
	 *
	 * The mapper scopes by recipient, so a notice addressed to somebody else
	 * simply does not come back and the caller learns nothing about it.
	 *
	 * @param int $id The notice's id.
	 * @param string $userId The caller's uid.
	 *
	 * @throws NotAuthorizedException When the notice is not the caller's.
	 *
	 * @return NotificationHistory The notice.
	 */
	private function requireOwn(int $id, string $userId): NotificationHistory {
		$row = $this->mapper->findOwn(id: $id, recipient: $userId);
		if ($row === null) {
			throw new NotAuthorizedException(message: 'That notification is not yours');
		}

		return $row;

	}//end requireOwn()

	/**
	 * The calling user's uid, or a refusal.
	 *
	 * @throws NotAuthorizedException When the caller is anonymous.
	 *
	 * @return string The uid.
	 */
	private function requireCaller(): string {
		$uid = $this->principals->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			throw new NotAuthorizedException(message: 'Clearing a notification needs a signed-in user');
		}

		return $uid;

	}//end requireCaller()
}//end class
