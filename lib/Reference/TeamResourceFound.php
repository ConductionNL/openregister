<?php

/**
 * OpenRegister team resource result.
 *
 * The rows one schema's search for a team page returned, and the schema's total for the team.
 *
 * @category Reference
 * @package  OCA\OpenRegister\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Reference;

/**
 * The rows one schema's search returned, and the schema's total for the team.
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */
final readonly class TeamResourceFound {

	/**
	 * Constructor.
	 *
	 * @param list<mixed> $rows  The rows returned.
	 * @param int         $total The schema's total for the team.
	 */
	public function __construct(
		public array $rows,
		public int $total,
	) {
	}//end __construct()
}//end class
