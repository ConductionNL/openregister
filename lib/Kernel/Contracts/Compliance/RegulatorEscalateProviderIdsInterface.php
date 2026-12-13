<?php
/**
 * RegulatorEscalateProviderIdsInterface: the ids of the registered DSAR regulator-escalation providers.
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

/**
 * Lists which DSAR regulator-escalation providers are registered, by id.
 *
 * The connection report (Integrations) reads it to tell the fail-closed default
 * apart from a configured provider; the GDPR provider registry (Compliance)
 * answers it and is bound to this contract.
 *
 * @spec openspec/specs/dsar-regulator-escalate-seam/spec.md
 */
interface RegulatorEscalateProviderIdsInterface {

	/**
	 * The stable id of the fail-closed default provider, which the default policy pack binds.
	 *
	 * @var string
	 */
	public const NULL_PROVIDER_ID = 'or.default.regulator-escalate.null';

	/**
	 * Return the ids of every registered provider.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/dsar-regulator-escalate-seam/spec.md
	 */
	public function listIds(): array;
}//end interface
