<?php

/**
 * Unit tests for ReportGroupedExtras.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use Error;
use OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportVocabularyRows;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The optional helpers of a grouped section are held as given, absent by default, and cannot be swapped afterwards.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras
 */
final class ReportGroupedExtrasTest extends TestCase {

	/**
	 * Without arguments a grouped section has none of the optional helpers.
	 *
	 * @return void
	 */
	public function testEveryHelperIsAbsentByDefault(): void {
		$extras = new ReportGroupedExtras();

		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
		$this->assertNull($extras->rollUps);
	}//end testEveryHelperIsAbsentByDefault()

	/**
	 * Each helper given is the very instance the section reads back.
	 *
	 * @return void
	 */
	public function testEachHelperGivenIsTheInstanceHeld(): void {
		$vocabulary = new ReportVocabularyRows(vocabularies: $this->createStub(VocabularyLabelsInterface::class));
		$multiValue = new ReportMultiValueGroups(
			services: new AggregationControllerServices(
				runner: $this->createStub(AggregationRunnerInterface::class),
				validator: $this->createStub(TimeseriesRequestValidator::class)
			)
		);
		$rollUps    = $this->createStub(ReportRollUpSection::class);

		$extras = new ReportGroupedExtras(vocabulary: $vocabulary, multiValue: $multiValue, rollUps: $rollUps);

		$this->assertSame($vocabulary, $extras->vocabulary);
		$this->assertSame($multiValue, $extras->multiValue);
		$this->assertSame($rollUps, $extras->rollUps);
	}//end testEachHelperGivenIsTheInstanceHeld()

	/**
	 * One helper can be given alone; the others stay absent.
	 *
	 * @return void
	 */
	public function testOneHelperAloneLeavesTheOthersAbsent(): void {
		$rollUps = $this->createStub(ReportRollUpSection::class);

		$extras = new ReportGroupedExtras(rollUps: $rollUps);

		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
		$this->assertSame($rollUps, $extras->rollUps);
	}//end testOneHelperAloneLeavesTheOthersAbsent()

	/**
	 * The helpers are fixed once the extras are built.
	 *
	 * @return void
	 */
	public function testTheHelpersCannotBeReplacedAfterwards(): void {
		$extras = new ReportGroupedExtras();

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$extras->rollUps = $this->createStub(ReportRollUpSection::class);
	}//end testTheHelpersCannotBeReplacedAfterwards()
}//end class
