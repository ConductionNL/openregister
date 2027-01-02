<?php

/**
 * Unit tests for TableCopy.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SharedSchema
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SharedSchema;

use OCA\OpenRegister\Service\SharedSchema\TableCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the operator-log summary of a completed table copy.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
#[CoversClass(TableCopy::class)]
final class TableCopyTest extends TestCase {

	/**
	 * The summary names the rows, both tables, the backup and the unmapped columns.
	 *
	 * @return void
	 */
	public function testTheSummaryNamesTheMove(): void {
		$copy = new TableCopy(sourceTable: 'oc_or_r1_s5', targetTable: 'oc_or_r2_s9', columns: ['id', 'naam']);

		$this->assertSame(
			'[SharedSchemaDedupe] Moved 12 row(s) from oc_or_r1_s5 to oc_or_r2_s9; source kept as oc_or_r1_s5_bak; 2 unmapped column(s): kleur, maat.',
			$copy->summary(result: ['rows' => 12, 'unmapped' => ['kleur', 'maat'], 'backup' => 'oc_or_r1_s5_bak'])
		);
	}//end testTheSummaryNamesTheMove()

	/**
	 * With nothing unmapped the summary says zero and lists nothing.
	 *
	 * @return void
	 */
	public function testTheSummaryWithNothingUnmapped(): void {
		$copy = new TableCopy(sourceTable: 'a', targetTable: 'b', columns: ['id']);

		$this->assertStringEndsWith(
			'; 0 unmapped column(s): .',
			$copy->summary(result: ['rows' => 0, 'unmapped' => [], 'backup' => 'a_bak'])
		);
	}//end testTheSummaryWithNothingUnmapped()
}//end class
