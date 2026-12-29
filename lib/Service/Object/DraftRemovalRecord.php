<?php

/**
 * The one audit-trail entry a removed draft leaves behind (decision 226).
 *
 * A draft is removed for good, with its files, also on a schema with an
 * archival block. What stays is one entry on OpenRegister's audit trail: who
 * removed it (the user, or which job), when, in which register and schema,
 * which object, and that it was a draft. Never what the draft held: the
 * entry is built from the object's identifiers alone, and no property value
 * is read.
 *
 * It is written through ObjectAuditRecorderInterface, the Core port behind the audit
 * trail's recordObjectEvent(), the entry
 * point every recorded moment that is not a plain change uses, so it is
 * hash-chained and shows where other audit rows show.
 *
 * Nothing here names an app or a procedure (decision 182).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the entry, and knows which job is removing drafts right now.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
 */
class DraftRemovalRecord {

	/**
	 * The audit action of the entry.
	 *
	 * @var string
	 */
	public const ACTION = 'draft.removed';

	/**
	 * The prefix of the actor id when a job removed the draft.
	 *
	 * @var string
	 */
	public const JOB_ACTOR_PREFIX = 'job:';

	/**
	 * The job that is removing drafts in this process right now, or null.
	 *
	 * Request-scoped: set for the length of one removal by {@see asJob()} and
	 * put back afterwards. A job has no session, so without it the entry
	 * could only say "system".
	 *
	 * @var string|null
	 */
	private static ?string $actingJob = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectAuditRecorderInterface $auditTrail Writes the hash-chained entry.
	 * @param LoggerInterface  $logger     Keeps the facts when the entry cannot be written.
	 */
	public function __construct(
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Run a removal as a named job, so its entry names that job.
	 *
	 * @param string        $job       The job, by a name an administrator recognises in the job list.
	 * @param callable(): T $operation The removal.
	 *
	 * @return T Whatever the removal returned.
	 *
	 * @template T
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
	 */
	public static function asJob(string $job, callable $operation): mixed {
		$previous = self::$actingJob;
		self::$actingJob = $job;

		try {
			return $operation();
		} finally {
			self::$actingJob = $previous;
		}
	}//end asJob()

	/**
	 * The job removing drafts in this process right now, or null when none is.
	 *
	 * @return string|null The job's name.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
	 */
	public static function actingJob(): ?string {
		return self::$actingJob;
	}//end actingJob()

	/**
	 * Write the entry for a draft that was just removed.
	 *
	 * Called after the row is gone, with the entity that was read before the
	 * delete. A failure to write does not bring the draft back, so it is
	 * logged as an error with the same facts and never thrown.
	 *
	 * @param RemovedDraft $removed The removed draft, with its register and schema.
	 *
	 * @return bool True when the entry was written.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
	 */
	public function write(RemovedDraft $removed): bool {
		$facts = $this->facts(removed: $removed);
		[$actorId, $actorName] = self::jobActor();

		return $this->record(
			entry: new ObjectAuditEntry(object: $removed->draft, action: self::ACTION, context: $facts, actorId: $actorId, actorName: $actorName)
		);
	}//end write()

	/**
	 * The acting job as the entry's actor id and name, or no actor outside a job.
	 *
	 * @return array{0: string|null, 1: string|null} The actor id and name.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
	 */
	private static function jobActor(): array {
		if (self::$actingJob === null) {
			return [null, null];
		}

		return [self::JOB_ACTOR_PREFIX . self::$actingJob, self::$actingJob];
	}//end jobActor()

	/**
	 * Write the entry, or log that it could not be written.
	 *
	 * @param ObjectAuditEntry $entry The removal's entry; its context holds the removal's facts.
	 *
	 * @return bool True when the entry was written.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-removing-a-draft-must-leave-one-audit-trail-entry-without-its-content
	 */
	private function record(ObjectAuditEntry $entry): bool {
		try {
			$this->auditTrail->writeObjectEvent(entry: $entry);

			return true;
		} catch (Throwable $exception) {
			$this->logger->error(
				message: '[DraftRemovalRecord] A draft was removed and its audit-trail entry could not be written',
				context: ($entry->context + ['uuid' => (string)$entry->object->getUuid(), 'exception' => $exception->getMessage()])
			);

			return false;
		}
	}//end record()

	/**
	 * What the entry says beside its own columns (actor, moment, register, schema, object).
	 *
	 * Identifiers only. The draft's property values are never read here, so
	 * no later change to this class can leak them by accident: there is no
	 * call to getObject() or jsonSerialize() to widen.
	 *
	 * @param RemovedDraft $removed The removed draft, with its register and schema.
	 *
	 * @return array<string, bool|string|null> The context of the entry.
	 */
	private function facts(RemovedDraft $removed): array {
		return [
			'status' => ObjectEntity::STATUS_DRAFT,
			'permanent' => true,
			'job' => self::$actingJob,
			'register' => $removed->register?->getSlug(),
			'schema' => $removed->schema?->getSlug(),
			'owner' => $removed->draft->getOwner(),
		];
	}//end facts()
}//end class
