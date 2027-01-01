<?php

/**
 * OpenRegister corrections.
 *
 * Correcting a mis-registered value is its own act: it needs a right, it needs
 * a reason, and it is recorded as a correction rather than as an update.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionRightCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Corrects a value on a record and records that it was a correction.
 *
 * WHY THIS IS A SEPARATE VERB.
 *
 * Every municipality corrects a mis-registered case, and the alternative today
 * is a database edit. An auditor's question is not "what changed" but "which
 * of these changes were corrections", and a trail that records a correction as
 * an ordinary update can only answer it by reading every diff and guessing
 * (D-3). Making it a distinct verb also lets an organisation grant correcting
 * narrowly, to the handful of people who should hold it, without granting
 * ordinary editing to nobody.
 *
 * WHY THE ENTRY IS RELABELLED RATHER THAN ADDED.
 *
 * The save runs normally, so inverse relations, events and everything else the
 * ordinary write path does still happen. The audit entry it wrote is then
 * relabelled a correction in place, which leaves exactly one entry for one
 * act. That is safe for one specific reason: `AuditTrailMapper` deliberately
 * does NOT seal a row on insert, leaving sealing to `AuditSealJob` five
 * minutes later, so the row this service amends is not yet part of the hash
 * chain. A row that IS sealed is never touched: the fallback writes a separate
 * correction entry instead, because rewriting a sealed row is tampering
 * whoever does it and for whatever reason.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
class CorrectionService implements CorrectionServiceInterface {

	/**
	 * The named right a correction requires.
	 *
	 * Seeded into the action matrix as admin-only rather than
	 * `@authenticated`, unlike the flow rights beside it. Those were seeded
	 * open because they were already open and naming them would have locked
	 * people out of something they could do yesterday. Correcting is new, so
	 * the narrow default is the honest one and an administrator widens it.
	 *
	 * @var string
	 */
	public const RIGHT = 'object.correct';

	/**
	 * The audit action a correction is recorded under.
	 *
	 * Filterable straight off `GET /api/objects/{r}/{s}/{id}/audit-trails`,
	 * because `action` is already in the mapper's filter allowlist.
	 *
	 * @var string
	 */
	public const ACTION = CorrectionAuditing::ACTION;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface     $objectService The write path a correction goes through.
	 * @param ActionRightCheckInterface     $actionAuth    The action-rights matrix.
	 * @param IUserSession                  $userSession   Resolves the correcting user.
	 * @param CorrectionAuditing            $auditing      The audit trail and the logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly ActionRightCheckInterface $actionAuth,
		private readonly IUserSession $userSession,
		private readonly CorrectionAuditing $auditing,
	) {
	}//end __construct()

	/**
	 * Correct one or more values on a record.
	 *
	 * @param CorrectionTarget $target The register, schema and object the correction is made on.
	 * @param array $values The properties to correct, mapped to their corrected values.
	 * @param string|null $reason Why the values are wrong. Required.
	 *
	 * @return array{object: ObjectEntity, audit: AuditTrail|null} The corrected record and its entry.
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the right is not held.
	 * @throws \OCA\OpenRegister\Exception\CorrectionRefusedException When there is no reason, or nothing to correct.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function correct(CorrectionTarget $target, array $values, ?string $reason): array {
		$user = $this->correctingUser();

		return $this->applyCorrection(
			user: $user,
			correction: new Correction(target: $target, reason: $reason, values: $values)
		);
	}//end correct()

	/**
	 * Write a checked correction through the save path and record it on the audit trail.
	 *
	 * @param IUser      $user       The correcting user, who holds the right.
	 * @param Correction $correction The record, the reason and the values.
	 *
	 * @return array{object: ObjectEntity, audit: AuditTrail|null} The corrected record and its entry.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function applyCorrection(IUser $user, Correction $correction): array {
		$existing  = $this->storedRecord(target: $correction->target);
		$before    = $existing->getObject();
		$corrected = $this->saveMerged(existing: $existing, correction: $correction, before: $before);
		$context   = $this->auditContext(user: $user, correction: $correction, before: $before);

		return ['object' => $corrected, 'audit' => $this->auditing->record(object: $corrected, context: $context)];
	}//end applyCorrection()

	/**
	 * Save the stored record with the corrected values laid over it.
	 *
	 * @param ObjectEntity         $existing   The stored record.
	 * @param Correction           $correction The record, the reason and the values.
	 * @param array<string, mixed> $before     The stored record's data.
	 *
	 * @return ObjectEntity The corrected record.
	 */
	private function saveMerged(ObjectEntity $existing, Correction $correction, array $before): ObjectEntity {
		return $this->objectService->saveObject(
			object: array_merge($before, $correction->values),
			options: new ObjectSaveOptions(
				target: $correction->target->findTarget(),
				uuid: $existing->getUuid()
			)
		);
	}//end saveMerged()

	/**
	 * The audit context of a correction: its reason, the right used, the actor and the changed fields.
	 *
	 * @param IUser                $user       The correcting user.
	 * @param Correction           $correction The record, the reason and the values.
	 * @param array<string, mixed> $before     The stored record's data.
	 *
	 * @return array<string, mixed> The audit context.
	 */
	private function auditContext(IUser $user, Correction $correction, array $before): array {
		$fields = $correction->fieldChanges(before: $before);

		return ['correction' => ['reason' => $correction->reason, 'right' => self::RIGHT, 'actor' => $user->getUID(), 'fields' => $fields]];
	}//end auditContext()

	/**
	 * The record as stored, read without RBAC: the right was checked on the caller.
	 *
	 * @param CorrectionTarget $target The register, schema and object id.
	 *
	 * @return ObjectEntity The stored record.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	private function storedRecord(CorrectionTarget $target): ObjectEntity {
		$this->objectService->setRegister(register: $target->register);
		$this->objectService->setSchema(schema: $target->schema);

		return $this->objectService->findSilent(
			id: $target->id,
			options: $target->findOptions(),
			_rbac: false,
			_multitenancy: false
		);
	}//end storedRecord()

	/**
	 * The signed-in user, who must hold the correction right.
	 *
	 * The right is named in the refusal, so a principal who does not hold it
	 * reads its name rather than "forbidden" and can ask an administrator for it.
	 *
	 * @return IUser
	 *
	 * @throws NotAuthorizedException When nobody is signed in, or the right is not held.
	 */
	private function correctingUser(): IUser {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'Sign in to correct a value.');
		}

		try {
			$this->actionAuth->requireAction(user: $user, action: self::RIGHT);
		} catch (Throwable $e) {
			$message = "Correcting a value needs the '" . self::RIGHT . "' right. " . $e->getMessage();
			throw new NotAuthorizedException(message: $message, code: 403, previous: $e);
		}

		return $user;
	}//end correctingUser()

}//end class
