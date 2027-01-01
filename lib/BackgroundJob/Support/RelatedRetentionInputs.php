<?php

/**
 * OpenRegister related retention inputs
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
 * The lookup and rules a related retention recalculation reads.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class RelatedRetentionInputs {
	/**
	 * Bundle the services.
	 *
	 * @param RelatedRetentionLookup $lookup Finds the dependant objects.
	 * @param RelatedRetentionRules  $rules  The retention index, calculator and service.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly RelatedRetentionLookup $lookup,
		public readonly RelatedRetentionRules $rules,
	) {
	}//end __construct()
}//end class
