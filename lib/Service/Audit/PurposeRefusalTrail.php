<?php

/**
 * Writes a doelbinding refusal to the audit trail fail-soft, and names what was being read.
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

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The bookkeeping half of {@see PurposeGuard}'s refusal: the audited target and the fail-soft write.
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
final class PurposeRefusalTrail {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger PSR-3 logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The audited target of a refused read: the register and schema ids.
	 *
	 * @param PurposeReadScope $scope The register and schema being read.
	 *
	 * @return AuditedObject The target.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function targetOf(PurposeReadScope $scope): AuditedObject {
		return new AuditedObject(register: $scope->register?->getId(), schema: $scope->schema?->getId());
	}//end targetOf()

	/**
	 * Run the write that records the refusal; log instead of failing when it throws.
	 *
	 * Fail-soft: a refusal that cannot be recorded is still a refusal. The
	 * read does not become permitted because the bookkeeping failed.
	 *
	 * @param PurposeRefusedException $refusal The refusal being recorded.
	 * @param Closure(): void         $write   Writes the refusal to the trail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function writeFailSoft(PurposeRefusedException $refusal, Closure $write): void {
		try {
			$write();
		} catch (Throwable $e) {
			$this->logUnrecordedRefusal(refusal: $refusal, error: $e);
		}
	}//end writeFailSoft()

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
