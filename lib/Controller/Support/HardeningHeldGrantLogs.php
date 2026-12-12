<?php

/**
 * OpenRegister held grant logs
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\AuthorizationAuditService;
use Psr\Log\LoggerInterface;

/**
 * Where an applied held grant is recorded.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningHeldGrantLogs {
	/**
	 * Bundle the services.
	 *
	 * @param AuthorizationAuditService $registerLog Records an applied register grant.
	 * @param AuthorizationAuditService $schemaLog   Records an applied schema grant.
	 * @param LoggerInterface           $logger      Records a log row that could not be written.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(
		public readonly AuthorizationAuditService $registerLog,
		public readonly AuthorizationAuditService $schemaLog,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
