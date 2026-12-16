<?php
/**
 * AnonymisationInterface: what a higher area asks of the anonymisation backend.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use OCA\OpenRegister\Kernel\Contracts\AnonymisationMethodsInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserCall;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;

/**
 * The anonymisation backend as Files and Configuration use it.
 *
 * Compliance owns backend selection, the OpenAnonymiser call and the
 * connection probe; entity recognition (Files) and the file settings screen
 * ask through this port instead of naming the backend service. The method
 * literals come from the Kernel AnonymisationMethodsInterface.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
 */
interface AnonymisationInterface extends AnonymisationMethodsInterface {

	/**
	 * The method entity recognition actually uses now, after the auto-select and availability rules.
	 *
	 * @return string One of AnonymisationMethodsInterface::METHODS.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
	 */
	public function effectiveMethod(): string;

	/**
	 * Send one signed request to the active OpenAnonymiser ExApp.
	 *
	 * @param AnonymiserCall $call The route, the body parameters and the HTTP method.
	 *
	 * @return array<string, mixed>|null The decoded answer, or null on failure.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function requestOpenAnonymiser(AnonymiserCall $call): ?array;

	/**
	 * Probe one method afresh and remember the result.
	 *
	 * @param string $method One of AnonymisationMethodsInterface::METHODS.
	 *
	 * @return ProbeResult The fresh probe result.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function testConnection(string $method): ProbeResult;
}//end interface
