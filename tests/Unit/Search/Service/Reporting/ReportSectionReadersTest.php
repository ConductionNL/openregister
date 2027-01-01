<?php

/**
 * Unit tests for ReportSectionReaders: the wired readers are handed out, and a missing
 * related reader falls back to one that refuses its sections.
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
use OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionReaders::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders::class)]
final class ReportSectionReadersTest extends TestCase {

	public function testTheWiredReadersAreHandedOut(): void {
		$related = new ReportRelatedReaders();
		$instance = new ReportInstanceObjects(
			$this->createMock(RegisterSchemaPairsInterface::class),
			new InstancePairAnswer($this->createMock(AdhocAggregationInterface::class), $this->createMock(LoggerInterface::class))
		);
		$readers = new ReportSectionReaders(related: $related, instance: $instance);

		$this->assertSame($related, $readers->related());
		$this->assertSame($instance, $readers->instance);
	}//end testTheWiredReadersAreHandedOut()

	public function testWithoutARelatedReaderItsSectionsAreRefused(): void {
		$readers = new ReportSectionReaders();

		$this->assertNull($readers->instance);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`currentValue` is not available here');
		$readers->related()->current();
	}//end testWithoutARelatedReaderItsSectionsAreRefused()
}//end class
