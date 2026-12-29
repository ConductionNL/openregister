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

use OCA\OpenRegister\Reference\TeamResourceFound;
use OCA\OpenRegister\Reference\TeamResourcePosition;
use OCA\OpenRegister\Reference\TeamResourceQuery;
use OCA\OpenRegister\Reference\TeamResourceSlice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The cursor a full page carries, and the query one schema's search sends.
 */
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourceSlice::class)]
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourcePosition::class)]
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourceFound::class)]
#[CoversClass(\OCA\OpenRegister\Reference\TeamResourceQuery::class)]
final class TeamResourceSliceTest extends TestCase {

	/**
	 * More rows of the schema continue on the next page, inside the same schema.
	 *
	 * @return void
	 */
	public function testRowsLeftInTheSchemaContinueThere(): void {
		$slice = $this->slice(schemaId: 3, offset: 0, rows: [[], []], total: 5);

		$this->assertSame('3:2', $slice->nextCursor(nextSchemaId: 9));
		$this->assertSame('3:2', $slice->nextCursor(nextSchemaId: null));
	}//end testRowsLeftInTheSchemaContinueThere()

	/**
	 * A schema read to its end points at the start of the next schema.
	 *
	 * @return void
	 */
	public function testAnExhaustedSchemaPointsToTheNextSchema(): void {
		$slice = $this->slice(schemaId: 3, offset: 4, rows: [[]], total: 5);

		$this->assertSame('9:0', $slice->nextCursor(nextSchemaId: 9));
	}//end testAnExhaustedSchemaPointsToTheNextSchema()

	/**
	 * The last schema read to its end ends the listing.
	 *
	 * @return void
	 */
	public function testTheLastExhaustedSchemaEndsTheListing(): void {
		$slice = $this->slice(schemaId: 9, offset: 0, rows: [], total: 0);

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
	/**
	 * The slice keeps the schema, rows and total, and ends where the start offset plus its rows reach.
	 *
	 * @return void
	 */
	public function testTheSliceEndsAfterItsRows(): void {
		$slice = $this->slice(schemaId: 7, offset: 20, rows: [['a'], ['b'], ['c']], total: 40);

		$this->assertSame(7, $slice->schemaId);
		$this->assertSame([['a'], ['b'], ['c']], $slice->rows);
		$this->assertSame(23, $slice->reached);
		$this->assertSame(40, $slice->total);
		$this->assertSame('7:23', $slice->nextCursor(nextSchemaId: 8));
	}//end testTheSliceEndsAfterItsRows()

	/**
	 * A slice of one schema's search, started at an offset.
	 *
	 * @param int         $schemaId The schema searched.
	 * @param int         $offset   Where the search started.
	 * @param list<mixed> $rows     The rows returned.
	 * @param int         $total    The schema's total for the team.
	 *
	 * @return TeamResourceSlice The slice.
	 */
	private function slice(int $schemaId, int $offset, array $rows, int $total): TeamResourceSlice {
		return new TeamResourceSlice(
			start: new TeamResourcePosition(schemaId: $schemaId, offset: $offset),
			found: new TeamResourceFound(rows: $rows, total: $total)
		);
	}//end slice()
}//end class
