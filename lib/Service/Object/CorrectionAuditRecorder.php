<?php

/**
 * OpenRegister correction audit recorder.
 *
 * Records a correction on the audit trail: relabels the entry the save wrote,
 * or writes a separate entry when that one is sealed or missing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Writes the audit entry for a correction that has landed.
 *
 * Split out of CorrectionService so the write path and the audit trail each
 * stay in their own class; see CorrectionService for why the entry is
 * relabelled rather than added.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-a-correction-is-its-own-act-with-a-required-reason-req-rgc-003
 */
final class CorrectionAuditRecorder {

	/**
	 * Constructor.
	 *
	 * @param CorrectionAuditing $auditing The audit trail and the logger.
	 */
	public function __construct(
		private readonly CorrectionAuditing $auditing,
	) {
	}//end __construct()

	/**
	 * Record that the write just made was a correction.
	 *
	 * Amends the entry the save wrote when it is still unsealed, which is the
	 * normal case, and writes a separate entry when it is not. Either way the
	 * trail ends up with an entry whose `action` is `correction` and whose
	 * `changed` carries the reason and both values.
	 *
	 * Fail-soft on the amend, and deliberately so: the object HAS been
	 * corrected by the time this runs, and losing the label is a smaller harm
	 * than a 500 that leaves the caller believing the correction did not land.
	 * The fallback entry covers the loss in every case it can.
	 *
	 * @param ObjectEntity $object  The corrected record.
	 * @param array        $context The correction context: reason, right, actor and fields.
	 *
	 * @return AuditTrail|null The correction entry, or null when the trail is switched off.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function record(ObjectEntity $object, array $context): ?AuditTrail {
		// No amendable entry: either the audit trail is switched off for this
		// schema, or the row was sealed between the save and here. Write the
		// correction as its own entry so the act is recorded either way.
		return $this->amendLastEntry(object: $object, context: $context) ?? $this->writeCorrectionEntry(object: $object, context: $context);
	}//end recordCorrection()

	/**
	 * Write the correction as an audit entry of its own.
	 *
	 * @param ObjectEntity $object  The corrected record.
	 * @param array        $context The correction context, carrying the actor.
	 *
	 * @return AuditTrail|null The entry, or null when it could not be written.
	 */
	private function writeCorrectionEntry(ObjectEntity $object, array $context): ?AuditTrail {
		$actor = $context['correction']['actor'];
		try {
			$options = new ObjectAuditEventOptions(actor: new NamedActor(id: $actor));

			$event = new ObjectAuditEvent(object: $object, action: CorrectionService::ACTION, context: $context, options: $options);

			return $this->auditing->auditTrailMapper->recordObjectEvent(event: $event);
		} catch (Throwable $e) {
			$this->auditing->logger->error(
				message: '[CorrectionService] The correction landed and the audit entry did not',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $object->getUuid(), 'error' => $e->getMessage()]
			);

			return null;
		}
	}//end writeCorrectionEntry()

	/**
	 * Relabel the entry the save just wrote, when it is still unsealed.
	 *
	 * Returns null when there is nothing to amend, which is the signal for the
	 * caller to write a separate entry instead.
	 *
	 * @param ObjectEntity $object The corrected record, carrying its last log.
	 * @param array $context The correction context to fold into `changed`.
	 *
	 * @return AuditTrail|null The amended entry, or null.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function amendLastEntry(ObjectEntity $object, array $context): ?AuditTrail {
		$entry = $this->unsealedLastEntry(object: $object);
		if ($entry === null) {
			return null;
		}

		$auditId = (int)$object->getLastLog()['id'];
		$entry->setAction(CorrectionService::ACTION);
		$entry->setChanged(array_merge($entry->getChanged(), $context));
		try {
			return $this->auditing->auditTrailMapper->update($entry);
		} catch (Throwable $e) {
			$this->auditing->logger->warning(
				message: '[CorrectionService] Could not relabel the audit entry as a correction',
				context: ['file' => __FILE__, 'line' => __LINE__, 'auditId' => $auditId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end amendLastEntry()

	/**
	 * The entry the save just wrote, when it can be found and is not sealed.
	 *
	 * A sealed row is part of the hash chain. Rewriting one is tampering
	 * whoever does it and for whatever reason, so it is left alone and the
	 * caller writes a separate entry.
	 *
	 * @param ObjectEntity $object The corrected record, carrying its last log.
	 *
	 * @return AuditTrail|null The entry, or null when there is none to amend.
	 */
	private function unsealedLastEntry(ObjectEntity $object): ?AuditTrail {
		$auditId = ($object->getLastLog()['id'] ?? null);
		if (is_numeric($auditId) === false) {
			return null;
		}

		try {
			$entry = $this->auditing->auditTrailMapper->find((int)$auditId);
		} catch (Throwable $e) {
			return null;
		}

		if ($entry->getHash() !== null) {
			return null;
		}

		return $entry;
	}//end unsealedLastEntry()
}//end class
