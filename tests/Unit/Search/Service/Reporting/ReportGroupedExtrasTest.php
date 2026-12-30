<?php

/**
 * Tests the holder that hands a grouped section its optional helpers to the template generator as one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportVocabularyRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(ReportGroupedExtras::class)]
final class ReportGroupedExtrasTest extends TestCase {
	/**
	 * Without helpers every slot is empty, so a section that needs one is refused or left unannotated.
	 *
	 * @return void
	 */
	public function testWithoutHelpersEverySlotIsNull(): void {
		$extras = new ReportGroupedExtras();

		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
		$this->assertNull($extras->rollUps);
	}//end testWithoutHelpersEverySlotIsNull()

	/**
	 * Each helper is kept in its own slot, as the very instance that was passed in.
	 *
	 * @return void
	 */
	public function testEachHelperKeepsItsOwnSlot(): void {
		$vocabulary = (new ReflectionClass(ReportVocabularyRows::class))->newInstanceWithoutConstructor();
		$multiValue = (new ReflectionClass(ReportMultiValueGroups::class))->newInstanceWithoutConstructor();
		$rollUps    = (new ReflectionClass(ReportRollUpSection::class))->newInstanceWithoutConstructor();

		$extras = new ReportGroupedExtras(vocabulary: $vocabulary, multiValue: $multiValue, rollUps: $rollUps);

		$this->assertSame($vocabulary, $extras->vocabulary);
		$this->assertSame($multiValue, $extras->multiValue);
		$this->assertSame($rollUps, $extras->rollUps);
	}//end testEachHelperKeepsItsOwnSlot()

	/**
	 * Passing one helper leaves the others empty, so each is optional on its own.
	 *
	 * @return void
	 */
	public function testOneHelperLeavesTheOthersEmpty(): void {
		$rollUps = (new ReflectionClass(ReportRollUpSection::class))->newInstanceWithoutConstructor();

		$extras = new ReportGroupedExtras(rollUps: $rollUps);

		$this->assertSame($rollUps, $extras->rollUps);
		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
	}//end testOneHelperLeavesTheOthersEmpty()

	/**
	 * The slots cannot be reassigned after the holder is built.
	 *
	 * @return void
	 */
	public function testTheSlotsAreReadOnly(): void {
		$extras = new ReportGroupedExtras();

		$this->expectException(\Error::class);
		$extras->vocabulary = null;
	}//end testTheSlotsAreReadOnly()
}//end class
