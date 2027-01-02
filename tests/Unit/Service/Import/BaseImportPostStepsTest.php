<?php

/**
 * BaseImportPostSteps writes a base's history and saved views after its tables.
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
use OCA\OpenRegister\Service\Import\BaseHistoryWrite;
use OCA\OpenRegister\Service\Import\BaseTable;
use OCA\OpenRegister\Service\Import\BaseImportHistory;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportWriteMode;
use OCA\OpenRegister\Service\Import\BaseImportTarget;
use OCA\OpenRegister\Service\Import\BaseImportPostSteps;
use OCA\OpenRegister\Service\Import\BaseImportViews;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseImportPostSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseImportPass::class)]
#[UsesClass(BaseImportTarget::class)]
#[UsesClass(BaseImportWriteMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseStagedImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(BaseColumnLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
final class BaseImportPostStepsTest extends TestCase {

	private function pass(): BaseImportPass {
		return new BaseImportPass(
			set: new BaseSet(name: 'Projecten', source: 'Baserow', tables: []),
			proposal: ['outcomes' => []],
			target: new BaseImportTarget(registerId: 3, schemaIds: ['Projects' => 10]),
			mode: new BaseImportWriteMode(policy: 'upsert', user: null)
		);
	}

	private static function staged(bool $views): BaseStagedImport {
		return new BaseStagedImport(job: ['id' => 7, 'startedBy' => 'beheer', 'parameters' => ['views' => $views]], path: '/tmp/x', user: null);
	}

	public function testViewsAreSavedForTheImportersRegisterAndSchemasWhenAsked(): void {
		$pass  = $this->pass();
		$views = $this->createMock(BaseImportViews::class);
		$views->expects($this->once())->method('save')->with($pass->set, 3, ['Projects' => 10], 'beheer')->willReturn([['view' => 'Grid']]);

		$steps = new BaseImportPostSteps(views: $views);

		self::assertSame(['views' => [['view' => 'Grid']]], $steps->views(staged: self::staged(views: true), pass: $pass));
	}

	public function testNoViewsAreSavedUnlessAsked(): void {
		$views = $this->createMock(BaseImportViews::class);
		$views->expects($this->never())->method('save');

		self::assertSame([], (new BaseImportPostSteps(views: $views))->views(staged: self::staged(views: false), pass: $this->pass()));
	}

	public function testWithoutAViewsWriterTheReportHasNoViews(): void {
		self::assertSame([], (new BaseImportPostSteps())->views(staged: self::staged(views: true), pass: $this->pass()));
	}

	public function testABaseWithoutHistoryTablesWritesNoHistory(): void {
		$history = $this->createMock(BaseImportHistory::class);
		$history->expects($this->never())->method('write');

		$steps = new BaseImportPostSteps(history: $history);

		self::assertSame([], $steps->historyReport(read: $this->pass()->set, pass: $this->pass()));
	}

	public function testWithoutAHistoryWriterTheReportHasNoHistory(): void {
		self::assertSame([], (new BaseImportPostSteps())->historyReport(read: $this->pass()->set, pass: $this->pass()));
	}

	public function testAHistoryTableIsWrittenOntoItsParentAndReported(): void {
		$set = new BaseSet(
			name: 'Meldingen',
			source: 'baserow',
			tables: [
				new BaseTable(name: 'Meldingen', columns: [new BaseColumn(name: 'Titel', type: BaseColumn::TYPE_STRING)], rows: ['1' => ['Titel' => 'Lantaarn kapot']]),
				new BaseTable(
					name: 'Historie',
					columns: [
						new BaseColumn(name: 'Status', type: BaseColumn::TYPE_STRING),
						new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen')),
					],
					rows: ['1' => ['Status' => 'Ontvangen', 'Melding' => ['1']]]
				),
			]
		);
		$pass    = new BaseImportPass(set: $set, proposal: ['outcomes' => []], target: new BaseImportTarget(registerId: 3, schemaIds: ['Meldingen' => 10]), mode: new BaseImportWriteMode(policy: 'upsert', user: null));
		$outcome = ['table' => 'Historie', 'parent' => 'Meldingen', 'entries' => 1, 'skipped' => 0];

		$history = $this->createMock(BaseImportHistory::class);
		$history->expects($this->once())->method('write')
			->with($this->callback(static fn (BaseHistoryWrite $write): bool => $write->table->name === 'Historie' && $write->entry['parent'] === 'Meldingen'), $pass)
			->willReturn($outcome);

		self::assertSame(['history' => [$outcome]], (new BaseImportPostSteps(history: $history))->historyReport(read: $set, pass: $pass));
	}

	public function testEveryHistoryTableIsWrittenInTheOrderTheBaseHoldsThem(): void {
		$set = new BaseSet(
			name: 'Meldingen',
			source: 'baserow',
			tables: [
				new BaseTable(name: 'Meldingen', columns: [new BaseColumn(name: 'Titel', type: BaseColumn::TYPE_STRING)], rows: ['1' => ['Titel' => 'Lantaarn kapot']]),
				new BaseTable(
					name: 'Historie',
					columns: [new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen'))],
					rows: ['1' => ['Melding' => ['1']]]
				),
				new BaseTable(
					name: 'Logboek',
					columns: [new BaseColumn(name: 'Melding', type: BaseColumn::TYPE_LINK, link: new BaseColumnLink(table: 'Meldingen'))],
					rows: ['1' => ['Melding' => ['1']]]
				),
			]
		);
		$pass    = new BaseImportPass(set: $set, proposal: ['outcomes' => []], target: new BaseImportTarget(registerId: 3, schemaIds: ['Meldingen' => 10]), mode: new BaseImportWriteMode(policy: 'upsert', user: null));
		$written = [];

		$history = $this->createMock(BaseImportHistory::class);
		$history->expects($this->exactly(2))->method('write')
			->willReturnCallback(static function (BaseHistoryWrite $write) use (&$written): array {
				$written[] = $write->table->name;
				return ['table' => $write->table->name, 'parent' => $write->entry['parent'], 'entries' => 1, 'skipped' => 0];
			});

		$report = (new BaseImportPostSteps(history: $history))->historyReport(read: $set, pass: $pass);

		self::assertSame(['Historie', 'Logboek'], $written);
		self::assertSame(['Historie', 'Logboek'], array_column($report['history'], 'table'));
	}
}//end class
