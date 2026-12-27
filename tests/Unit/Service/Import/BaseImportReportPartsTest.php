<?php

/**
 * BaseImportReportPartsTest: the history and saved-views entries of a base import report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;
use OCA\OpenRegister\Service\Import\BaseImportHistory;
use OCA\OpenRegister\Service\Import\BaseImportPass;
use OCA\OpenRegister\Service\Import\BaseImportReportParts;
use OCA\OpenRegister\Service\Import\BaseImportViews;
use OCA\OpenRegister\Service\Import\BaseSet;
use OCA\OpenRegister\Service\Import\BaseStagedImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseImportReportParts::class)]
#[UsesClass(BaseImportPass::class)]
#[UsesClass(BaseSet::class)]
#[UsesClass(BaseStagedImport::class)]
final class BaseImportReportPartsTest extends TestCase {
	private function pass(): BaseImportPass {
		return new BaseImportPass(set: new BaseSet(name: 'Base', source: 'baserow', tables: []), proposal: [], registerId: 3, schemaIds: ['a' => 4], policy: 'upsert', user: null);
	}//end pass()

	public function testViewsAreSavedOnlyWhenTheJobAsksForThem(): void {
		$views = $this->createMock(BaseImportViews::class);
		$views->expects($this->once())->method('save')->with($this->anything(), 3, ['a' => 4], 'beheer')->willReturn([['saved' => 1]]);
		$parts = new BaseImportReportParts(views: $views, history: null);

		$asked = new BaseStagedImport(job: ['parameters' => ['views' => true], 'startedBy' => 'beheer'], path: '/x', user: null);
		$notAsked = new BaseStagedImport(job: ['parameters' => ['views' => false], 'startedBy' => 'beheer'], path: '/x', user: null);

		$this->assertSame(['views' => [['saved' => 1]]], $parts->views(staged: $asked, pass: $this->pass()));
		$this->assertSame([], $parts->views(staged: $notAsked, pass: $this->pass()));
	}//end testViewsAreSavedOnlyWhenTheJobAsksForThem()

	public function testWithoutAViewsWriterNothingIsReported(): void {
		$parts = new BaseImportReportParts(views: null, history: null);
		$asked = new BaseStagedImport(job: ['parameters' => ['views' => true], 'startedBy' => 'beheer'], path: '/x', user: null);

		$this->assertSame([], $parts->views(staged: $asked, pass: $this->pass()));
	}//end testWithoutAViewsWriterNothingIsReported()

	public function testABaseWithoutHistoryTablesReportsNoHistory(): void {
		$history = $this->createMock(BaseImportHistory::class);
		$history->expects($this->never())->method('write');
		$parts = new BaseImportReportParts(views: null, history: $history);

		$this->assertSame([], $parts->historyReport(read: new BaseSet(name: 'Base', source: 'baserow', tables: []), pass: $this->pass()));
	}//end testABaseWithoutHistoryTablesReportsNoHistory()
}//end class
