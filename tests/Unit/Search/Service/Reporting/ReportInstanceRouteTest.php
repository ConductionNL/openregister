<?php

/**
 * Unit tests for ReportInstanceRoute: an instance-wide section goes to the instance runner,
 * any other section to none, and an instance-wide section without a runner is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer;
use OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects;
use OCA\OpenRegister\Search\Service\Reporting\ReportInstanceRoute;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportInstanceRoute::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportInstanceRouteTest extends TestCase {

	private function runner(): ReportInstanceObjects {
		return new ReportInstanceObjects(
			$this->createMock(RegisterSchemaPairsInterface::class),
			new InstancePairAnswer($this->createMock(AdhocAggregationInterface::class), $this->createMock(LoggerInterface::class))
		);
	}//end runner()

	public function testAnInstanceWideSectionGoesToTheInstanceRunner(): void {
		$runner = $this->runner();
		$source = new ReportSectionSource(['dataSource' => ['scope' => 'instance']], []);

		$this->assertSame($runner, (new ReportInstanceRoute())->runner($runner, $source));
	}//end testAnInstanceWideSectionGoesToTheInstanceRunner()

	public function testAScopedSectionGoesToNoInstanceRunner(): void {
		$source = new ReportSectionSource(['dataSource' => ['register' => 'zaken', 'schema' => 'case']], []);

		$this->assertNull((new ReportInstanceRoute())->runner($this->runner(), $source));
		$this->assertNull((new ReportInstanceRoute())->runner(null, $source), 'a scoped section needs no instance runner');
	}//end testAScopedSectionGoesToNoInstanceRunner()

	public function testAnInstanceWideSectionWithoutARunnerIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`scope: instance` is not available here');
		(new ReportInstanceRoute())->runner(null, new ReportSectionSource(['dataSource' => ['scope' => 'instance']], []));
	}//end testAnInstanceWideSectionWithoutARunnerIsRefused()
}//end class
