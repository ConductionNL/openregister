<?php

/**
 * OpenRegister correction auditing: the trail a correction is recorded on and the logger for when that fails
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\NamedActor;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Correction auditing: the trail a correction is recorded on and the logger for when that fails.
 *
 * Records a landed correction on the trail: relabels the unsealed entry the
 * save wrote, or writes a separate entry when that one is sealed or missing.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class CorrectionAuditing {
	/**
	 * The audit action a correction is recorded under.
	 *
	 * @var string
	 */
	public const ACTION = 'correction';

	/**
	 * Bundle the services.
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper The audit trail.
	 * @param LoggerInterface           $logger           PSR logger.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function __construct(
		public readonly AuditTrailMapperInterface $auditTrailMapper,
		public readonly LoggerInterface $logger,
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
	}//end record()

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

			$event = new ObjectAuditEvent(object: $object, action: self::ACTION, context: $context, options: $options);

			return $this->auditTrailMapper->recordObjectEvent(event: $event);
		} catch (Throwable $e) {
			$this->logger->error(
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
		$entry->setAction(self::ACTION);
		$entry->setChanged(array_merge($entry->getChanged(), $context));

		return $this->storeAmendedEntry(entry: $entry, auditId: $auditId);
	}//end amendLastEntry()

	/**
	 * Store the relabelled entry; null, logged, when the store fails.
	 *
	 * @param AuditTrail $entry   The entry relabelled as a correction.
	 * @param int        $auditId Its id, for the log line.
	 *
	 * @return AuditTrail|null The stored entry, or null.
	 */
	private function storeAmendedEntry(AuditTrail $entry, int $auditId): ?AuditTrail {
		try {
			return $this->auditTrailMapper->update($entry);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[CorrectionService] Could not relabel the audit entry as a correction',
				context: ['file' => __FILE__, 'line' => __LINE__, 'auditId' => $auditId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end storeAmendedEntry()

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
			$entry = $this->auditTrailMapper->find((int)$auditId);
		} catch (Throwable $e) {
			return null;
		}

		if ($entry->getHash() !== null) {
			return null;
		}

		return $entry;
	}//end unsealedLastEntry()
}//end class
