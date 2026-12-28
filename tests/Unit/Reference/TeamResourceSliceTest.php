<?php

/**
 * Tests for TeamResourceSlice and TeamResourceQuery.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Reference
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

namespace OCA\OpenRegister\Tests\Unit\Reference;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Reference\TeamResourceQuery;
use OCA\OpenRegister\Reference\TeamResourceSlice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The cursor a full page carries, and the query one schema's search sends.
 */
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourceSlice::class)]
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourceQuery::class)]
final class TeamResourceSliceTest extends TestCase {

	/**
	 * More rows of the schema continue on the next page, inside the same schema.
	 *
	 * @return void
	 */
	public function testRowsLeftInTheSchemaContinueThere(): void {
		$slice = new TeamResourceSlice(schemaId: 3, rows: [[], []], reached: 2, total: 5);

		$this->assertSame('3:2', $slice->nextCursor(nextSchemaId: 9));
		$this->assertSame('3:2', $slice->nextCursor(nextSchemaId: null));
	}//end testRowsLeftInTheSchemaContinueThere()

	/**
	 * A schema read to its end points at the start of the next schema.
	 *
	 * @return void
	 */
	public function testAnExhaustedSchemaPointsToTheNextSchema(): void {
		$slice = new TeamResourceSlice(schemaId: 3, rows: [[]], reached: 5, total: 5);

		$this->assertSame('9:0', $slice->nextCursor(nextSchemaId: 9));
	}//end testAnExhaustedSchemaPointsToTheNextSchema()

	/**
	 * The last schema read to its end ends the listing.
	 *
	 * @return void
	 */
	public function testTheLastExhaustedSchemaEndsTheListing(): void {
		$slice = new TeamResourceSlice(schemaId: 9, rows: [], reached: 0, total: 0);

		$this->assertNull($slice->nextCursor(nextSchemaId: null));
	}//end testTheLastExhaustedSchemaEndsTheListing()

	/**
	 * The search query names the schema as a one-item list, the team on its property, and the window.
	 *
	 * @return void
	 */
	public function testTheQueryNamesSchemaTeamAndWindow(): void {
		$query = new TeamResourceQuery(teamId: 'wijkteam', schemaId: 3, teamProperty: 'afdeling');

		$this->assertSame(
			[
				'@self' => ['schema' => [3]],
				'afdeling' => 'wijkteam',
				'_limit' => 10,
				'_offset' => 20,
			],
			$query->toSearchQuery(limit: 10, offset: 20)
		);
	}//end testTheQueryNamesSchemaTeamAndWindow()
}//end class
