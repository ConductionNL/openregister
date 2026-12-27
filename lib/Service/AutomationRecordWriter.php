<?php

/**
 * OpenRegister AutomationRecordWriter
 *
 * Writes automation run records, quietly: a record that cannot be written
 * never stops the step it records.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/automation-run-records/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\AutomationRecord;
use OCA\OpenRegister\Db\AutomationRecordMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRun;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps and stores automation run records (ADR-022: OpenRegister runs the step, so it records it).
 *
 * @spec openspec/changes/automation-run-records/design.md
 */
class AutomationRecordWriter implements NotificationRunRecorderInterface {

	/**
	 * Constructor.
	 *
	 * @param AutomationRecordMapper $mapper The record store.
	 * @param LoggerInterface        $logger Logs a record that could not be written.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	public function __construct(
		private readonly AutomationRecordMapper $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A new record of a kind for an object, not yet written.
	 *
	 * Delegates to {@see AutomationRecordDraft::of()}.
	 *
	 * @param string            $kind   The record kind.
	 * @param mixed             $key    The declaration's key (anything but text counts as none).
	 * @param string            $name   The notification slug or the action name.
	 * @param ObjectEntity|null $object The object the run was for.
	 *
	 * @return AutomationRecord The record.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function draft(string $kind, mixed $key, string $name, ?ObjectEntity $object): AutomationRecord {
		return AutomationRecordDraft::of(kind: $kind, key: $key, name: $name, object: $object);
	}//end draft()

	/**
	 * Stamp and store a record. A failure is logged, never thrown.
	 *
	 * @param AutomationRecord $record The record.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	public function write(AutomationRecord $record): void {
		$record->setRecordedAt(new DateTime('now', new DateTimeZone('UTC')));
		try {
			$this->mapper->insert($record);
		} catch (Throwable $e) {
			$this->logger->warning(self::failureMessage(record: $record, error: $e));
		}
	}//end write()

	/**
	 * The warning for a record that could not be written.
	 *
	 * @param AutomationRecord $record The record.
	 * @param Throwable        $error  Why it was not written.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	private static function failureMessage(AutomationRecord $record, Throwable $error): string {
		return sprintf(
			'[AutomationRecordWriter] could not record %s "%s" for object %s: %s',
			$record->getKind(),
			$record->getName(),
			(string)$record->getObjectUuid(),
			$error->getMessage()
		);
	}//end failureMessage()

	/**
	 * Record one evaluated notification rule. A failure is logged, never thrown.
	 *
	 * @param NotificationRun $run The evaluated rule.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	#[\Override]
	public function recordNotificationRun(NotificationRun $run): void {
		$subject = $run->subject;
		$result  = $run->result;
		$record  = self::draft(kind: AutomationRecord::KIND_NOTIFICATION, key: $subject->key, name: $subject->name, object: $subject->object);
		$record->setEventId($subject->eventId);
		$record->setOutcome($result->outcome);
		$record->setReason($result->reason);
		if ($result->message !== null) {
			$record->setMessage($result->message);
		}

		$record->setChannels($result->channels);
		$this->write(record: $record);
	}//end recordNotificationRun()
}//end class
