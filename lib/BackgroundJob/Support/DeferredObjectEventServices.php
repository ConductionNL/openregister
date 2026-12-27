<?php

/**
 * OpenRegister deferred object event services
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
 * What a deferred object event job runs on: its inputs and its outputs.
 *
 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
 */
final class DeferredObjectEventServices {
	/**
	 * Bundle the services.
	 *
	 * @param DeferredObjectEventInputs  $inputs  The object lookup and the actor.
	 * @param DeferredObjectEventOutputs $outputs The event platform and the snapshots.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/specs/object-write-performance/spec.md
	 */
	public function __construct(
		public readonly DeferredObjectEventInputs $inputs,
		public readonly DeferredObjectEventOutputs $outputs,
	) {
	}//end __construct()
}//end class
