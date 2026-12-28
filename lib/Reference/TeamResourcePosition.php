<?php

/**
 * OpenRegister team resource position.
 *
 * Where one schema's search for a team page starts: the schema and the offset inside it.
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
 * The schema searched and the offset inside it where the search starts.
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */
final readonly class TeamResourcePosition {

	/**
	 * Constructor.
	 *
	 * @param int $schemaId The schema searched.
	 * @param int $offset   The offset inside the schema where the search starts.
	 */
	public function __construct(
		public int $schemaId,
		public int $offset,
	) {
	}//end __construct()
}//end class
