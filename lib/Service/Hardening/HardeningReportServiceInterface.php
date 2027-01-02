<?php

/**
 * The hardening controls and observations the hardening-report template and route read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

/**
 * The hardening controls and observations the hardening-report template and route read.
 *
 * Bound to HardeningReportService in ContractBindings. Every method is described on HardeningReportService.
 */
interface HardeningReportServiceInterface {

	/**
	 * Every control, with the value in force and the floor beside it.
	 *
	 * @return array<int, HardeningControl> The rows.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-the-instance-reports-every-control-against-a-declared-floor-and-refuses-a-change-that-weakens-one-req-ihc-006
	 */
	public function controls(): array;

	/**
	 * What the platform is observed to do: brute-force state, throttled surfaces, origins, address allowlists and password policy.
	 *
	 * @return array<string, mixed> The observations.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
	 */
	public function observed(): array;
}//end interface
