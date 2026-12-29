<?php

/**
 * Where a plan-item timer refusal is reported.
 *
 * The log for every refusal, and the markers that remember an item left
 * active without its statutory expiry timer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use Psr\Log\LoggerInterface;

/**
 * The log and the unarmed-timer markers, passed together.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
 */
final class CaseTimerReporting {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface          $logger  Failure reporting.
	 * @param UnarmedTimerMarkers|null $markers Where an item whose statutory expiry could not be armed is remembered.
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		public readonly ?UnarmedTimerMarkers $markers = null,
	) {

	}//end __construct()
}//end class
