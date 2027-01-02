<?php

/**
 * BaseHistoryTablesTest: which tables of a base count as history.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseColumnLink;
use OCA\OpenRegister\Service\Import\BaseHistoryTables;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseTable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseHistoryTables::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(BaseColumnLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
final class BaseHistoryTablesTest extends TestCase {

	public function testATableNamedHistoryWithOneLinkIsHistoryOfThatTable(): void {
		$history = BaseHistoryTables::detect(set: $this->base(historyName: 'Statushistorie'));

		$this->assertSame(['Statushistorie' => ['parent' => 'Meldingen', 'column' => 'Melding']], $history);
	}

	public function testDutchAndEnglishNamesCount(): void {
		foreach (['Geschiedenis', 'Wijzigingen', 'Logboek', 'Change log', 'status_log', 'History'] as $name) {
			$this->assertArrayHasKey($name, BaseHistoryTables::detect(set: $this->base(historyName: $name)), $name);
		}
	}

	public function testANameThatOnlyContainsLogIsNotHistory(): void {
		foreach (['Logistiek', 'Catalogus', 'Blogposts'] as $name) {
			$this->assertSame([], BaseHistoryTables::detect(set: $this->base(historyName: $name)), $name);
		}
	}

	public function testAHistoryNameWithTwoLinksOrNoneIsAnOrdinaryTable(): void {
		$twoLinks = new BaseSet(
			name: 'b',
			source: 'baserow',
			tables: [
				new BaseTable(name: 'Meldingen', columns: [new BaseColumn(name: 'Titel', type: BaseColumn::TYPE_STRING)], rows: []),
				new BaseTable(name: 'Medewerkers', columns: [new BaseColumn(name: 'Naam', type: BaseColumn::TYPE_STRING)], rows: []),
				new BaseTable(
					name: 'Statushistorie',
					columns: [
						new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen')),
						new BaseColumn(name: 'Door', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Medewerkers')),
					],
					rows: []
				),
				new BaseTable(name: 'Geschiedenis', columns: [new BaseColumn(name: 'Tekst', type: BaseColumn::TYPE_STRING)], rows: []),
			]
		);

		$this->assertSame([], BaseHistoryTables::detect(set: $twoLinks));
	}

	public function testAHistoryTableLinkingToItselfIsNotHistory(): void {
		$set = new BaseSet(
			name: 'b',
			source: 'baserow',
			tables: [new BaseTable(name: 'Historie', columns: [new BaseColumn(name: 'Vorige', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Historie'))], rows: [])]
		);

		$this->assertSame([], BaseHistoryTables::detect(set: $set));
	}

	public function testWithoutDropsTheHistoryTableAndTheReverseLinksToIt(): void {
		$set     = $this->base(historyName: 'Statushistorie', reverseLink: true);
		$without = BaseHistoryTables::without(set: $set, history: BaseHistoryTables::detect(set: $set));

		$this->assertSame(['Meldingen'], array_keys($without->tables));
		$this->assertSame(['Titel'], array_map(static fn (BaseColumn $column): string => $column->name, $without->tables['Meldingen']->columns));
		$this->assertSame($set->tables['Meldingen']->rows, $without->tables['Meldingen']->rows);
	}

	public function testABaseWithoutHistoryIsLeftAsItIs(): void {
		$set = $this->base(historyName: 'Taken');

		$this->assertSame($set, BaseHistoryTables::without(set: $set, history: BaseHistoryTables::detect(set: $set)));
	}

	public function testTheSummaryNamesTheParentAndTheRows(): void {
		$set = $this->base(historyName: 'Statushistorie');

		$this->assertSame(
			['Statushistorie' => ['parent' => 'Meldingen', 'rows' => 3]],
			BaseHistoryTables::summary(set: $set, history: BaseHistoryTables::detect(set: $set))
		);
	}

	private function base(string $historyName, bool $reverseLink=false): BaseSet {
		$meldingen = [new BaseColumn(name: 'Titel', type: BaseColumn::TYPE_STRING)];
		if ($reverseLink === true) {
			$meldingen[] = new BaseColumn(name: $historyName, type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: $historyName));
		}

		return new BaseSet(
			name: 'Meldingen',
			source: 'baserow',
			tables: [
				new BaseTable(name: 'Meldingen', columns: $meldingen, rows: ['1' => ['Titel' => 'Losse stoeptegel'], '2' => ['Titel' => 'Lantaarn kapot']]),
				new BaseTable(
					name: $historyName,
					columns: [
						new BaseColumn(name: 'Status', type: BaseColumn::TYPE_STRING),
						new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen')),
					],
					rows: [
						'1' => ['Status' => 'Ontvangen', 'Melding' => ['1']],
						'2' => ['Status' => 'In behandeling', 'Melding' => ['1']],
						'3' => ['Status' => 'Ontvangen', 'Melding' => ['2']],
					]
				),
			]
		);
	}
}
