<?php

/**
 * How a declared action runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

/**
 * How a declared action runs.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-a-declared-action-may-carry-inputs-a-precondition-surfaces-and-one-body
 */
final readonly class ObjectActionExecution {

	/**
	 * Describe it.
	 *
	 * @param ObjectActionBody      $run    The body kind, body, mode and `next` hint.
	 * @param ObjectActionRunPolicy $policy The confirmation, elevations and reversibility.
	 */
	public function __construct(
		public ObjectActionBody $run,
		public ObjectActionRunPolicy $policy,
	) {
	}//end __construct()
}//end class
