<?php

/**
 * Who a run parked for consent waits between: the principal whose grant is missing and the identity it would act as.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * The two identities of a missing delegation grant: who declared it, and who the run would act as.
 *
 * Read by {@see FlowConsentParking::parkFor()} through {@see ConsentAsk}.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class ConsentParties {
	/**
	 * Constructor.
	 *
	 * @param string $declaredBy The principal whose grant is missing.
	 * @param string $runAs      The identity it would act as.
	 */
	public function __construct(
		public readonly string $declaredBy,
		public readonly string $runAs,
	) {
	}//end __construct()
}//end class
