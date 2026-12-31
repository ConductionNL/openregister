<?php

/**
 * OpenRegister OriginalRetentionJob
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\File;
use Throwable;

/**
 * Deletes, once a day, the unredacted originals whose deletion date has
 * passed, through the file delete path and with an audit row naming the
 * original, the redacted copy and the rule.
 *
 * An original whose object is under an active legal hold, or nominated to be
 * kept (`bewaren`), stays, is reported as held and is asked again on the
 * next run. An object that cannot be read is held too: a hold that cannot
 * be checked is not assumed absent.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
class OriginalRetentionJob extends TimedJob {

	/**
	 * The audit action of a deletion by this job.
	 */
	public const AUDIT_ACTION = 'file.original_retention_deleted';

	/**
	 * The hold reasons.
	 */
	public const HELD_LEGAL_HOLD = 'legal-hold';

	public const HELD_NOMINATION_KEEP = 'nomination-keep';

	public const HELD_OBJECT_UNREADABLE = 'object-unreadable';

	/**
	 * The nominations that keep an object permanently; the same values as
	 * Service\Archival\self::RETAIN_PERMANENTLY_ALIASES, restated
	 * so this Files job does not reach into the Compliance area.
	 */
	private const RETAIN_PERMANENTLY_ALIASES = ['retain_permanently', 'bewaren', 'blijvend_bewaren'];

	/**
	 * The status a row closes with per outcome; a failed delete keeps it scheduled.
	 */
	private const CLOSING_STATUS = [
		'gone'    => OriginalCustody::STATUS_GONE,
		'deleted' => OriginalCustody::STATUS_DELETED,
	];

	/**
	 * Constructor.
	 *
	 * @param OriginalRetentionReads  $reads  The clock, the custody rows, the objects and the root folder.
	 * @param OriginalRetentionWrites $writes The file delete path, the audit row and the run's report.
	 */
	public function __construct(
		private readonly OriginalRetentionReads $reads,
		private readonly OriginalRetentionWrites $writes,
	) {
		parent::__construct(time: $reads->time);
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Delete the originals that are due, and log what was deleted and held.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob's signature.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		$now    = DateTime::createFromInterface($this->time->getDateTime());
		$report = ['deleted' => [], 'held' => [], 'gone' => [], 'failed' => []];
		foreach ($this->reads->custody->findDue(now: $now) as $row) {
			$outcome = $this->handle(row: $row, now: $now);
			$report[$outcome['outcome']][] = $outcome['entry'];
		}

		$this->writes->logger->info(
			message: '[OriginalRetentionJob] Originals past their retention handled',
			context: self::reportContext(report: $report)
		);
	}//end run()

	/**
	 * The run's log context: how many were deleted and gone, and which were held or failed.
	 *
	 * @param array{deleted: list<array>, held: list<array>, gone: list<array>, failed: list<array>} $report The run's outcomes.
	 *
	 * @return array<string, mixed>
	 */
	private static function reportContext(array $report): array {
		return [
			'deleted' => count($report['deleted']),
			'held' => $report['held'],
			'gone' => count($report['gone']),
			'failed' => $report['failed'],
		];
	}//end reportContext()

	/**
	 * Delete, hold or skip one original.
	 *
	 * @param OriginalCustody $row The custody row.
	 * @param DateTime        $now The run's moment.
	 *
	 * @return array{outcome: string, entry: array<string, int|string>}
	 */
	private function handle(OriginalCustody $row, DateTime $now): array {
		$entry  = ['originalFileId' => $row->getOriginalFileId()];
		$object = $this->objectOf(row: $row);
		$held   = $this->holdReason(object: $object);
		if ($held !== null) {
			// Still scheduled: once the hold is released or the nomination
			// changes, a later run deletes it.
			$this->close(row: $row, outcome: ['status' => OriginalCustody::STATUS_SCHEDULED, 'at' => $now, 'reason' => $held]);
			return ['outcome' => 'held', 'entry' => $entry + ['reason' => $held]];
		}

		$result = $this->deleteOriginal(row: $row, object: $object);
		$status = (self::CLOSING_STATUS[$result['outcome']] ?? null);
		if ($status !== null) {
			// A failed delete is left scheduled: the next run tries again.
			$this->close(row: $row, outcome: ['status' => $status, 'at' => $now, 'reason' => null]);
		}

		return ['outcome' => $result['outcome'], 'entry' => $entry + $result['entry']];
	}//end handle()

	/**
	 * Delete one original that may go, and audit the delete.
	 *
	 * @param OriginalCustody   $row    The custody row.
	 * @param ObjectEntity|null $object The object the original belongs to.
	 *
	 * @return array{outcome: string, entry: array<string, string>} Gone, failed or deleted, with the error when it failed.
	 */
	private function deleteOriginal(OriginalCustody $row, ObjectEntity|null $object): array {
		$file = $this->originalFile(fileId: $row->getOriginalFileId());
		if ($file === null) {
			return ['outcome' => 'gone', 'entry' => []];
		}

		try {
			if ($this->writes->deleter->deleteFile(file: $file, object: $object) === false) {
				return ['outcome' => 'failed', 'entry' => []];
			}
		} catch (Throwable $error) {
			return ['outcome' => 'failed', 'entry' => ['error' => $error->getMessage()]];
		}

		$this->writeAudit(row: $row, object: $object);
		return ['outcome' => 'deleted', 'entry' => []];
	}//end deleteOriginal()

	/**
	 * The object the original belongs to, or null when it cannot be read.
	 *
	 * @param OriginalCustody $row The custody row.
	 *
	 * @return ObjectEntity|null
	 */
	private function objectOf(OriginalCustody $row): ?ObjectEntity {
		if ($row->getObjectUuid() === '') {
			return null;
		}

		try {
			return $this->reads->objects->findSilent(id: $row->getObjectUuid(), _rbac: false, _multitenancy: false);
		} catch (Throwable $unreadable) {
			return null;
		}
	}//end objectOf()

	/**
	 * Why the original must stay, or null when it may go.
	 *
	 * @param ObjectEntity|null $object The object, or null when it could not be read.
	 *
	 * @return string|null One of the HELD_ constants, or null.
	 */
	private function holdReason(ObjectEntity|null $object): string|null {
		if ($object === null) {
			return self::HELD_OBJECT_UNREADABLE;
		}

		if ($object->hasActiveLegalHold() === true) {
			return self::HELD_LEGAL_HOLD;
		}

		if (self::nominatedToKeep(object: $object) === true) {
			return self::HELD_NOMINATION_KEEP;
		}

		return null;
	}//end holdReason()

	/**
	 * Whether the object's retention or TMLO archive nomination says to keep it permanently.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private static function nominatedToKeep(ObjectEntity $object): bool {
		$nominations = [
			(($object->getRetention() ?? [])['archiefnominatie'] ?? null),
			(($object->getTmlo() ?? [])['archiefnominatie'] ?? null),
		];
		foreach ($nominations as $nomination) {
			if (is_string($nomination) === true
				&& in_array(strtolower($nomination), self::RETAIN_PERMANENTLY_ALIASES, true) === true
			) {
				return true;
			}
		}

		return false;
	}//end nominatedToKeep()

	/**
	 * The original file, or null when it is gone.
	 *
	 * @param int $fileId The original's id.
	 *
	 * @return File|null
	 */
	private function originalFile(int $fileId): ?File {
		try {
			$node = ($this->reads->rootFolder->getById($fileId)[0] ?? null);
		} catch (Throwable $unreachable) {
			return null;
		}

		if (($node instanceof File) === false) {
			return null;
		}

		return $node;
	}//end originalFile()

	/**
	 * The audit row of a deletion: the original, the redacted copy and the rule.
	 *
	 * @param OriginalCustody $row    The custody row.
	 * @param ObjectEntity    $object The object.
	 *
	 * @return void
	 */
	private function writeAudit(OriginalCustody $row, ObjectEntity $object): void {
		try {
			$this->writes->audit->logFileAction(
				object: $object,
				fileId: $row->getOriginalFileId(),
				action: self::AUDIT_ACTION,
				data: self::auditData(row: $row)
			);
		} catch (Throwable $error) {
			$this->writes->logger->error(
				message: '[OriginalRetentionJob] The original was deleted but its audit row could not be written',
				context: ['originalFileId' => $row->getOriginalFileId(), 'error' => $error->getMessage()]
			);
		}
	}//end writeAudit()

	/**
	 * The audit data of a deletion: the original, the redacted copy, the rule and the retention.
	 *
	 * @param OriginalCustody $row The custody row.
	 *
	 * @return array<string, mixed>
	 */
	private static function auditData(OriginalCustody $row): array {
		return [
			'originalFileId' => $row->getOriginalFileId(),
			'redactedCopyFileId' => $row->getCopyFileId(),
			'rule' => 'anonymisation.' . RedactionSettingsInterface::ORIGINAL_RETENTION_KEY,
			'retention' => $row->getRetention(),
			'deleteAfter' => $row->getDeleteAfter()?->format(DATE_ATOM),
		];
	}//end auditData()

	/**
	 * Record what the job did with a row.
	 *
	 * @param OriginalCustody                                        $row     The custody row.
	 * @param array{status: string, at: DateTime, reason: ?string} $outcome The new status, the run's moment and why it was held.
	 *
	 * @return void
	 */
	private function close(OriginalCustody $row, array $outcome): void {
		$row->setStatus($outcome['status']);
		$row->setOutcomeAt($outcome['at']);
		$row->setOutcomeReason($outcome['reason']);
		$this->reads->custody->update(entity: $row);
	}//end close()
}//end class
