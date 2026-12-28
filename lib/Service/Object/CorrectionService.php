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
use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ActionRightCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use OCP\IUserSession;
use Throwable;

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
	public const ACTION = 'correction';

	/**
	 * Checks the correction and writes it through the save path.
	 *
	 * @var CorrectionWrite
	 */
	private readonly CorrectionWrite $write;

	/**
	 * Records the correction on the audit trail.
	 *
	 * @var CorrectionAuditRecorder
	 */
	private readonly CorrectionAuditRecorder $recorder;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface     $objectService The write path a correction goes through.
	 * @param ActionRightCheckInterface     $actionAuth    The action-rights matrix.
	 * @param IUserSession                  $userSession   Resolves the correcting user.
	 * @param CorrectionAuditing            $auditing      The audit trail and the logger.
	 */
	public function __construct(
		ObjectOperationsInterface $objectService,
		private readonly ActionRightCheckInterface $actionAuth,
		private readonly IUserSession $userSession,
		CorrectionAuditing $auditing,
	) {
		$this->write    = new CorrectionWrite(objectService: $objectService);
		$this->recorder = new CorrectionAuditRecorder(auditing: $auditing);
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
	 * @throws CorrectionRefusedException When there is no reason, or nothing to correct.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function correct(CorrectionTarget $target, array $values, ?string $reason): array {
		$user    = $this->correctingUser();
		$written = $this->write->apply(
			actor: $user->getUID(),
			sent: new Correction(target: $target, reason: (string)$reason, values: $values)
		);

		return ['object' => $written['object'], 'audit' => $this->recorder->record(object: $written['object'], context: $written['context'])];
	}//end correct()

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
