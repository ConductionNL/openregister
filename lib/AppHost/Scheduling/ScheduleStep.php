<?php

/**
 * OpenRegister ScheduleStep
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Scheduling;

/**
 * When a compiled schedule fires and the one allow-listed step it runs.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
final readonly class ScheduleStep {
	/**
	 * The step.
	 *
	 * @param string                                             $cron The cron expression it fires on.
	 * @param array{type: string, config: array<string, string>} $node The allow-listed step.
	 */
	public function __construct(
		public string $cron,
		public array $node,
	) {
	}//end __construct()
}//end class
