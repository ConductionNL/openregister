<?php

/**
 * Records a doelbinding refusal on the audit trail, fail-soft.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the refusal {@see PurposeGuard} raised to the trail, and logs when it cannot.
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
final class PurposeRefusalRecorder {

	/**
	 * Constructor.
	 *
	 * @param AuditRecorderInterface $audit  Records the refusal.
	 * @param LoggerInterface        $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly AuditRecorderInterface $audit,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the refusal on the trail.
	 *
	 * A refused read is the interesting event. "Who tried to read the BRP
	 * without naming a grondslag" is a question a functionaris
	 * gegevensbescherming asks, and a refusal that leaves no trace answers it
	 * with silence.
	 *
	 * Fail-soft: a refusal that cannot be recorded is still a refusal. The
	 * read does not become permitted because the bookkeeping failed.
	 *
	 * @param PurposeRefusedException $refusal The refusal to record.
	 * @param PurposeReadScope        $scope   The register and schema being read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function record(PurposeRefusedException $refusal, PurposeReadScope $scope): void {
		try {
			$target = new AuditedObject(register: $scope->register?->getId(), schema: $scope->schema?->getId());
			$this->audit->recordPurposeRefusal(
				refusal: new PurposeRefusal(rule: $refusal->getRule(), purpose: $refusal->getPurpose(), target: $target)
			);
		} catch (Throwable $e) {
			$this->logUnrecordedRefusal(refusal: $refusal, error: $e);
		}
	}//end record()

	/**
	 * Log a refusal that could not be recorded on the trail.
	 *
	 * @param PurposeRefusedException $refusal The refusal.
	 * @param Throwable               $error   Why recording it failed.
	 *
	 * @return void
	 */
	private function logUnrecordedRefusal(PurposeRefusedException $refusal, Throwable $error): void {
		$this->logger->error(
			message: '[Doelbinding] The refusal could not be recorded on the trail.',
			context: [
				'rule' => $refusal->getRule(),
				'error' => $error->getMessage(),
			]
		);
	}//end logUnrecordedRefusal()
}//end class
