<?php

/**
 * OpenRegister auto-transition run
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

use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;

/**
 * What an automatic transition run needs: the forwarded-actor port and the moves it makes.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AutoTransitionRun {
	/**
	 * Bundle the services.
	 *
	 * @param ActorForwardedRunInterface $forwarded Runs the work as the actor captured with the entries.
	 * @param AutoTransitionServices     $moves     The actor check, entry re-fetch, the transition engine and the pass.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly ActorForwardedRunInterface $forwarded,
		public readonly AutoTransitionServices $moves,
	) {
	}//end __construct()
}//end class
