<?php

/**
 * OpenRegister deferred entry job services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

/**
 * What every deferred-entry job runs on: the job runtime (clock and log) and the forwarding that
 * replays its entries under the captured actor.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class DeferredEntryJobServices {
	/**
	 * Bundle the services.
	 *
	 * @param JobRuntime              $runtime The scheduler clock and the run log.
	 * @param DeferredEntryForwarding $entries The actor-forwarded run and the entry re-read.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly JobRuntime $runtime,
		public readonly DeferredEntryForwarding $entries,
	) {
	}//end __construct()
}//end class
