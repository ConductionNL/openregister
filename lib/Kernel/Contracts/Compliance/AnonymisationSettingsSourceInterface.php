<?php
/**
 * AnonymisationSettingsSourceInterface: where the anonymisation backend reads its settings.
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
 * The stored anonymisation settings, as the settings owner reads them.
 *
 * The anonymisation backend (Compliance) needs the organisation's
 * anonymisation block; the file settings (Configuration) own it and bind
 * their answer to this port, so the backend never names a settings handler.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
 */
interface AnonymisationSettingsSourceInterface {

	/**
	 * The anonymisation settings block, read as a settings read returns it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
	 */
	public function anonymisationSettings(): array;
}//end interface
