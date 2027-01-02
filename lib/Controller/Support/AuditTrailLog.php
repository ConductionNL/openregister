<?php

/**
 * OpenRegister audit trail domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use OCA\OpenRegister\Service\LogServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * The domain services of the audit trail API.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 */
final class AuditTrailLog {

	/**
	 * Lists the trail within one caller's read scope.
	 *
	 * @var ReadableAuditTrailListerInterface
	 */
	public readonly ReadableAuditTrailListerInterface $readableLister;

	/**
	 * The audit page's keyset list and export.
	 *
	 * @var AuditTrailPageServiceInterface
	 */
	public readonly AuditTrailPageServiceInterface $auditPage;

	/**
	 * The log service
	 *
	 * @var LogServiceInterface
	 */
	public readonly LogServiceInterface $logService;

	/**
	 * The audit hash chain service
	 *
	 * @var AuditHashServiceInterface
	 */
	public readonly AuditHashServiceInterface $auditHashService;

	/**
	 * Logs an object history lookup that failed.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param AuditTrailReading $reading The readable lister and the page.
	 * @param AuditTrailLogging $logging The log, the hash check and the logger.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	public function __construct(AuditTrailReading $reading, AuditTrailLogging $logging) {
		$this->readableLister   = $reading->readableLister;
		$this->auditPage        = $reading->auditPage;
		$this->logService       = $logging->log->logService;
		$this->auditHashService = $logging->log->auditHashService;
		$this->logger           = $logging->logger;
	}//end __construct()
}//end class
