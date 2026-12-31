<?php

/**
 * The refusals and notes of one DMN import: a refusal blocks the import, a note does not, and a
 * report can take over another's entries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn;

use OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */
#[CoversClass(DmnMappingReport::class)]
class DmnMappingReportTest extends TestCase {
	public function testAFreshReportRefusesNothing(): void {
		$report = new DmnMappingReport();

		$this->assertFalse($report->refused());
		$this->assertSame(['refusals' => [], 'notes' => []], $report->jsonSerialize());
	}//end testAFreshReportRefusesNothing()

	public function testARefusalNamesTheElementAndReasonAndBlocksTheImport(): void {
		$report = new DmnMappingReport();
		$report->refuse('decision#d1', 'FEEL expression not supported');

		$this->assertTrue($report->refused());
		$this->assertSame(
			[['element' => 'decision#d1', 'reason' => 'FEEL expression not supported']],
			$report->refusals()
		);
	}//end testARefusalNamesTheElementAndReasonAndBlocksTheImport()

	public function testANoteLosesNothingSoTheImportIsNotRefused(): void {
		$report = new DmnMappingReport();
		$report->note('diagram', 'layout skipped');

		$this->assertFalse($report->refused());
		$this->assertSame([['element' => 'diagram', 'note' => 'layout skipped']], $report->notes());
		$this->assertSame([], $report->refusals());
	}//end testANoteLosesNothingSoTheImportIsNotRefused()

	public function testAbsorbingTakesOverBothListsInOrderAndLeavesTheOtherIntact(): void {
		$own = new DmnMappingReport();
		$own->refuse('a', 'one');
		$own->note('n1', 'first');
		$other = new DmnMappingReport();
		$other->refuse('b', 'two');
		$other->note('n2', 'second');

		$own->absorb($other);

		$this->assertSame(
			[['element' => 'a', 'reason' => 'one'], ['element' => 'b', 'reason' => 'two']],
			$own->refusals()
		);
		$this->assertSame(
			[['element' => 'n1', 'note' => 'first'], ['element' => 'n2', 'note' => 'second']],
			$own->notes()
		);
		$this->assertCount(1, $other->refusals());
	}//end testAbsorbingTakesOverBothListsInOrderAndLeavesTheOtherIntact()

	public function testAbsorbingAReportWithRefusalsRefusesTheReceiver(): void {
		$own = new DmnMappingReport();
		$other = new DmnMappingReport();
		$other->refuse('x', 'nope');

		$own->absorb($other);

		$this->assertTrue($own->refused());
	}//end testAbsorbingAReportWithRefusalsRefusesTheReceiver()

	public function testAbsorbingAnEmptyReportChangesNothing(): void {
		$own = new DmnMappingReport();
		$own->note('n', 'kept');

		$own->absorb(new DmnMappingReport());

		$this->assertSame([['element' => 'n', 'note' => 'kept']], $own->notes());
		$this->assertFalse($own->refused());
	}//end testAbsorbingAnEmptyReportChangesNothing()
}//end class
