<?php

/**
 * BaseSet trims to the first rows of each table for a trial import.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\TestCase;

/**
 * A trial import reads the same base with fewer rows (REQ-WBB-001).
 */
final class BaseSetTest extends TestCase {

	private function base(): BaseSet {
		return new BaseSet(
			'Meldingen',
			'airtable',
			[
				new BaseTable('Wijken', [new BaseColumn('Naam', BaseColumn::TYPE_STRING)], ['w1' => ['Naam' => 'Noord'], 'w2' => ['Naam' => 'Zuid']]),
				new BaseTable(
					'Meldingen',
					[new BaseColumn('Wijk', BaseColumn::TYPE_LINK, new BaseColumnLink('Wijken'))],
					['m1' => ['Wijk' => ['w2']], 'm2' => ['Wijk' => ['w1']], 'm3' => ['Wijk' => ['w1']]]
				),
			]
		);
	}

	public function testFirstRowsKeepsAtMostTheLimitPerTableWithTheirIds(): void {
		$trial = $this->base()->firstRows(1);

		$this->assertSame(['Meldingen', 'airtable'], [$trial->name, $trial->source]);
		$this->assertSame(['w1' => ['Naam' => 'Noord']], $trial->table('Wijken')->rows);
		$this->assertSame(['m1' => ['Wijk' => ['w2']]], $trial->table('Meldingen')->rows);
		$this->assertSame('Wijken', $trial->table('Meldingen')->columns[0]->linkTable);
	}

	public function testALimitAboveTheRowCountKeepsEveryRow(): void {
		$base = $this->base();

		$this->assertSame($base->table('Meldingen')->rows, $base->firstRows(100)->table('Meldingen')->rows);
	}
}
