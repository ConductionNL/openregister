<?php

/**
 * OpenRegister team resource query.
 *
 * One search for the objects of one schema that a team owns: the team, the
 * schema and its owning-team property.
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
 * The search for one schema's objects owned by a team.
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */
final class TeamResourceQuery {

	/**
	 * Constructor.
	 *
	 * @param string $teamId       The team.
	 * @param int    $schemaId     The schema.
	 * @param string $teamProperty The schema's property naming the owning team.
	 */
	public function __construct(
		public readonly string $teamId,
		public readonly int $schemaId,
		public readonly string $teamProperty,
	) {
	}//end __construct()

	/**
	 * The query the object search takes for one window of the schema's objects.
	 *
	 * The schema goes as a one-item list: a schema without its register
	 * resolves no single table, while a schema list is a multi-schema search
	 * that finds the owning register itself.
	 *
	 * @param int $limit  How many objects to fetch.
	 * @param int $offset Where to start inside the schema.
	 *
	 * @return array<string, mixed> The search query.
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
	 */
	public function toSearchQuery(int $limit, int $offset): array {
		return [
			'@self' => ['schema' => [$this->schemaId]],
			$this->teamProperty => $this->teamId,
			'_limit' => $limit,
			'_offset' => $offset,
		];
	}//end toSearchQuery()
}//end class
