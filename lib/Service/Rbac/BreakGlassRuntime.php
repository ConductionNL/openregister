<?php

/**
 * OpenRegister BreakGlassRuntime
 *
 * The administered limit, the clock and the log a break-glass grant is judged with
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The administered limit, the clock and the log a break-glass grant is judged with ({@see BreakGlassService}).
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final class BreakGlassRuntime {
	/**
	 * Bundle the services.
	 *
	 * @param IAppConfig      $appConfig The administered limit.
	 * @param ITimeFactory    $clock     Now.
	 * @param LoggerInterface $logger    Says why something answered no.
	 */
	public function __construct(
		public readonly IAppConfig $appConfig,
		public readonly ITimeFactory $clock,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
