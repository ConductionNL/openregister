<?php

/**
 * OpenRegister team resource slice.
 *
 * What one schema's search returned for a team page: the rows, the schema's
 * total for the team, and where the next page starts.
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
 * The rows one schema's search returned, and the cursor that follows them.
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */
final class TeamResourceSlice {

	/**
	 * Constructor.
	 *
	 * @param int         $schemaId The schema searched.
	 * @param list<mixed> $rows     The rows returned.
	 * @param int         $reached  The offset inside the schema just after the last row.
	 * @param int         $total    The schema's total for the team.
	 */
	public function __construct(
		public readonly int $schemaId,
		public readonly array $rows,
		public readonly int $reached,
		public readonly int $total,
	) {
	}//end __construct()

	/**
	 * The cursor of the page that follows a full page ending in this slice.
	 *
	 * More rows of this schema continue in it; otherwise the next schema starts
	 * at its beginning, and after the last schema there is no next page.
	 *
	 * @param int|null $nextSchemaId The schema after this one, or null when this is the last.
	 *
	 * @return string|null The cursor, or null on the last page.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	public function nextCursor(?int $nextSchemaId): ?string {
		if ($this->reached < $this->total) {
			return $this->schemaId . ':' . $this->reached;
		}

		if ($nextSchemaId === null) {
			return null;
		}

		return $nextSchemaId . ':0';
	}//end nextCursor()
}//end class
