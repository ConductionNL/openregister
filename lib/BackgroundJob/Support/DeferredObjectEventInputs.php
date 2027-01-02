<?php

/**
 * OpenRegister deferred object event inputs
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
 * What a deferred object event dispatch reads: the object lookup and the actor it restores.
 *
 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
 */
final class DeferredObjectEventInputs {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredObjectEventLookup $lookup Finds the objects the deferred events are about.
	 * @param DeferredObjectEventActor  $actor  Restores and clears the acting user.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	public function __construct(
		public readonly DeferredObjectEventLookup $lookup,
		public readonly DeferredObjectEventActor $actor,
	) {
	}//end __construct()
}//end class
