<?php

/**
 * OpenRegister ActingHumanGuard delegation services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Service\Delegation\DelegationResolver;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * How ActingHumanGuard judges a named human: the delegation resolver, the moment, and where a verified pair goes.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */
final class ActingHumanDelegationServices {
	/**
	 * Bundle the services.
	 *
	 * @param DelegationResolver $resolver Judges whether the principal may act as the named human.
	 * @param ActingHumanContext $context  Receives the verified pair for the audit row.
	 * @param ITimeFactory       $time     The moment the delegation is judged at.
	 */
	public function __construct(
		public readonly DelegationResolver $resolver,
		public readonly ActingHumanContext $context,
		public readonly ITimeFactory $time,
	) {
	}//end __construct()
}//end class
