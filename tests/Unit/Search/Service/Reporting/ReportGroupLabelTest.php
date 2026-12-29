<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportGroupLabel: a group is named by its label before its key, and a
 * projected bucket reads `<label> (forecast)`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportGroupLabel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupLabel::class)]
final class ReportGroupLabelTest extends TestCase {

	public function testAProjectedBucketReadsAsForecast(): void {
		$this->assertSame('2027-01 (forecast)', (new ReportGroupLabel())->of(['key' => '2027-01', 'forecast' => true]));
	}

	public function testTheLabelComesBeforeTheKey(): void {
		$this->assertSame('Open', (new ReportGroupLabel())->of(['key' => 'open', 'label' => 'Open']));
		$this->assertSame('2026-12', (new ReportGroupLabel())->of(['key' => '2026-12', 'value' => 4]));
		$this->assertSame('', (new ReportGroupLabel())->of([]));
	}
}
