<?php

/**
 * OpenRegister auto transition run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

/**
 * What an automatic transition job runs: the actor it runs as and the transition services.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class AutoTransitionRun {
	/**
	 * Bundle the services.
	 *
	 * @param AutoTransitionActor    $actor The forwarded run and the user lookup.
	 * @param AutoTransitionServices $moves The entry resolver, transition engine and pass.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly AutoTransitionActor $actor,
		public readonly AutoTransitionServices $moves,
	) {
	}//end __construct()
}//end class
