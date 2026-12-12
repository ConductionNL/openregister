<?php

/**
 * OpenRegister held grant targets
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

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\RegisterServiceInterface;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandlerInterface;

/**
 * The definitions a confirmed held grant is applied to, and where it is recorded.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */
final class HardeningHeldGrantTargets {
	/**
	 * Bundle the services.
	 *
	 * @param RegisterServiceInterface      $registers     Applies a register grant.
	 * @param SchemaMapperInterface         $schemas       Applies a schema grant.
	 * @param RegisterCacheHandlerInterface $registerCache Dropped after a register grant.
	 * @param HardeningHeldGrantLogs        $logs          Record an applied grant.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
	 */
	public function __construct(
		public readonly RegisterServiceInterface $registers,
		public readonly SchemaMapperInterface $schemas,
		public readonly RegisterCacheHandlerInterface $registerCache,
		public readonly HardeningHeldGrantLogs $logs,
	) {
	}//end __construct()
}//end class
