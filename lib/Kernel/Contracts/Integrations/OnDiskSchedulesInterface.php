<?php
/**
 * OnDiskSchedulesInterface: the schedules installed apps declare on disk, by app.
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
 * The ids of the schedules each installed app declares in its on-disk manifest.
 *
 * The scheduling repair step (Processes) reports the schedules nobody published;
 * Integrations reads the manifests and binds its loader in its own wiring.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
interface OnDiskSchedulesInterface {

	/**
	 * The schedule ids per installed app that declares at least one schedule.
	 *
	 * @return array<string, list<string>> App id => the ids of its declared schedules, in manifest order.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function scheduleIdsByApp(): array;
}//end interface
