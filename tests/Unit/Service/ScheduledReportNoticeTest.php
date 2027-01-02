<?php

/**
 * Unit tests for ScheduledReportNotice.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Service\ScheduledReportNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ScheduledReportNotice::class)]
final class ScheduledReportNoticeTest extends TestCase {

	public function testItCarriesTheSubjectAndTheParametersItWasBuiltWith(): void {
		$parameters = ['report' => 'Weekly intake', 'rows' => 12, 'nested' => ['a' => 1]];

		$notice = new ScheduledReportNotice('report_ready', $parameters);

		$this->assertSame('report_ready', $notice->subject);
		$this->assertSame($parameters, $notice->parameters);
	}//end testItCarriesTheSubjectAndTheParametersItWasBuiltWith()

	public function testAnEmptyParameterListStaysEmpty(): void {
		$notice = new ScheduledReportNotice('report_failed', []);

		$this->assertSame('report_failed', $notice->subject);
		$this->assertSame([], $notice->parameters);
	}//end testAnEmptyParameterListStaysEmpty()

	public function testTheNoticeCannotBeChangedAfterItIsBuilt(): void {
		$notice = new ScheduledReportNotice('report_ready', ['rows' => 1]);

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$notice->subject = 'other';
	}//end testTheNoticeCannotBeChangedAfterItIsBuilt()

	public function testTheParametersCannotBeReplacedAfterTheNoticeIsBuilt(): void {
		$notice = new ScheduledReportNotice('report_ready', ['rows' => 1]);

		$this->expectException(Error::class);
		$this->expectExceptionMessageMatches('/readonly/');

		$notice->parameters = ['rows' => 2];
	}//end testTheParametersCannotBeReplacedAfterTheNoticeIsBuilt()
}//end class
