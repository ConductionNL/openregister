<?php
/**
 * ParkedHandoffDrainInterface: drains the queue-mode handoffs parked until a provider appears.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Drains parked queue-mode handoffs.
 *
 * The drain triggers (a schema saved, an app enabled) ask; the handoff
 * engine (Integrations) answers and is bound to this contract.
 */
interface ParkedHandoffDrainInterface {

	/**
	 * Drain parked queue entries whose kind now resolves to a provider.
	 *
	 * @param string|null $kindUri Drain only entries parked for this kind (null = all parked kinds).
	 *
	 * @return array{drained: int, failed: int, skipped: int} Drain summary.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function drainParked(?string $kindUri = null): array;
}//end interface
