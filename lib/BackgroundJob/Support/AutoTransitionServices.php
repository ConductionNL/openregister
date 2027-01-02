<?php

/**
 * OpenRegister auto transition services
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

use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPassInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;

/**
 * What checks a queued automatic move's actor, re-fetches its object, resumes its pass and applies the move.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AutoTransitionServices {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredEntryObjectResolverInterface $resolver Stale-safe entry re-fetch.
	 * @param TransitionEngineInterface                     $engine   The one path every automatic move goes through.
	 * @param AutoTransitionPassInterface          $pass     The pass, resumed with the entry's carried lineage.
	 * @param AutoTransitionActorCheck             $actors   Whether the captured user may still act.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly DeferredEntryObjectResolverInterface $resolver,
		public readonly TransitionEngineInterface $engine,
		public readonly AutoTransitionPassInterface $pass,
		public readonly AutoTransitionActorCheck $actors,
	) {
	}//end __construct()
}//end class
