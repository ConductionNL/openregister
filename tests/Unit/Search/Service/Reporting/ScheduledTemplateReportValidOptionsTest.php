<?php

/**
 * ScheduledTemplateReport::validOptions, the instance entry point of the options check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ScheduledTemplateReport;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The instance check answers and refuses exactly as the static one.
 */
final class ScheduledTemplateReportValidOptionsTest extends TestCase {

	/**
	 * The report, built without its generator and finder: the options check uses neither.
	 *
	 * @return ScheduledTemplateReport
	 */
	private function report(): ScheduledTemplateReport {
		return (new ReflectionClass(ScheduledTemplateReport::class))->newInstanceWithoutConstructor();
	}//end report()

	public function testValidOptionsAreNormalisedWithTheDefaults(): void {
		$this->assertSame(
			['templateId' => 'jaarverslag', 'period' => 'previous-month', 'format' => 'pdf'],
			$this->report()->validOptions(['templateId' => ' jaarverslag '])
		);
		$this->assertSame(
			['templateId' => '12', 'period' => 'previous-week', 'format' => 'ods'],
			$this->report()->validOptions(['templateId' => 12, 'period' => 'previous-week', 'format' => 'ODS'])
		);
	}//end testValidOptionsAreNormalisedWithTheDefaults()

	public function testOptionsWithoutATemplateAreRefusedWithTheSameSentence(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('options.templateId is required for a report-template report.');

		$this->report()->validOptions(['templateId' => '  ', 'period' => 'previous-day']);
	}//end testOptionsWithoutATemplateAreRefusedWithTheSameSentence()

	public function testOptionsThatAreNoListAreRefused(): void {
		$this->expectExceptionMessage('A report-template report needs options with a templateId.');

		$this->report()->validOptions('jaarverslag');
	}//end testOptionsThatAreNoListAreRefused()
}//end class
