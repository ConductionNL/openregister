<?php

/**
 * Unit test of ReportGroupedExtras: the optional helpers of a grouped section.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\VocabularyLabelsInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportVocabularyRows;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Without helpers a grouped section reads no vocabulary, adds no multi-value note and refuses a roll-up;
 * the helpers it is given are the ones it keeps.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportGroupedExtrasTest extends TestCase {

	/**
	 * Built with nothing, every helper is absent.
	 *
	 * @return void
	 */
	public function testWithoutHelpersEveryHelperIsAbsent(): void {
		$extras = new ReportGroupedExtras();

		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
		$this->assertNull($extras->rollUps);
	}//end testWithoutHelpersEveryHelperIsAbsent()

	/**
	 * Each helper passed in is kept as the same instance.
	 *
	 * @return void
	 */
	public function testKeepsTheHelpersItIsGiven(): void {
		$vocabulary = new ReportVocabularyRows($this->createMock(VocabularyLabelsInterface::class));
		$multiValue = new ReportMultiValueGroups(
			new AggregationControllerServices(
				$this->createMock(AggregationRunnerInterface::class),
				$this->createMock(TimeseriesRequestValidator::class)
			)
		);
		$rollUps = new ReportRollUpSection($this->createMock(ReportRowReader::class), $this->createMock(IL10N::class));

		$extras = new ReportGroupedExtras($vocabulary, $multiValue, $rollUps);

		$this->assertSame($vocabulary, $extras->vocabulary);
		$this->assertSame($multiValue, $extras->multiValue);
		$this->assertSame($rollUps, $extras->rollUps);
	}//end testKeepsTheHelpersItIsGiven()

	/**
	 * One helper may be given alone; the others stay absent.
	 *
	 * @return void
	 */
	public function testOneHelperAloneLeavesTheOthersAbsent(): void {
		$rollUps = new ReportRollUpSection($this->createMock(ReportRowReader::class), $this->createMock(IL10N::class));

		$extras = new ReportGroupedExtras(rollUps: $rollUps);

		$this->assertNull($extras->vocabulary);
		$this->assertNull($extras->multiValue);
		$this->assertSame($rollUps, $extras->rollUps);
	}//end testOneHelperAloneLeavesTheOthersAbsent()

	/**
	 * The slots cannot be reassigned after the holder is built.
	 *
	 * @return void
	 */
	public function testTheSlotsAreReadOnly(): void {
		$extras = new ReportGroupedExtras();

		$this->expectException(exception: \Error::class);
		$extras->vocabulary = null;
	}//end testTheSlotsAreReadOnly()
}//end class
