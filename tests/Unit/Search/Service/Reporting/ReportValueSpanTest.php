<?php

/**
 * Unit tests for ReportValueSpan: what a per-object report value reads.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-reports-must-offer-percentiles-and-histograms-over-per-object-values
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
class ReportValueSpanTest extends TestCase {

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']], section: []);
	}

	public function testAFieldSpanReadsThatFieldOnly(): void {
		$span = new ReportValueSpan(source: self::source(), read: ['filter' => ['status' => 'open'], 'value' => ['field' => 'amount']]);

		$this->assertSame('amount', $span->field());
		$this->assertTrue($span->names());
		$this->assertSame(['amount'], $span->readFields());
		$this->assertSame(['status' => 'open'], $span->filter);
	}

	public function testADatesSpanReadsBothDatesButNotToday(): void {
		$span = new ReportValueSpan(
			source: self::source(),
			read: ['value' => ['dates' => ['later' => 'TODAY', 'earlier' => 'startedAt']]]
		);

		$this->assertNull($span->field());
		$this->assertTrue($span->names());
		$this->assertSame(['TODAY', 'startedAt', 'days'], [$span->later(), $span->earlier(), $span->unit()]);
		$this->assertSame(['startedAt'], $span->readFields());
	}

	public function testANamedUnitIsKept(): void {
		$span = new ReportValueSpan(
			source: self::source(),
			read: ['value' => ['dates' => ['later' => 'closedAt', 'earlier' => 'startedAt', 'unit' => 'hours']]]
		);

		$this->assertSame('hours', $span->unit());
		$this->assertSame(['closedAt', 'startedAt'], $span->readFields());
	}

	public function testASpanWithoutAFieldOrBothDatesNamesNothing(): void {
		$onlyLater = new ReportValueSpan(source: self::source(), read: ['value' => ['dates' => ['later' => 'closedAt']]]);
		$badDates  = new ReportValueSpan(source: self::source(), read: ['value' => ['dates' => 'closedAt']]);
		$empty     = new ReportValueSpan(source: self::source(), read: []);

		$this->assertFalse($onlyLater->names());
		$this->assertSame('', $onlyLater->earlier());
		$this->assertFalse($badDates->names());
		$this->assertSame('', $badDates->later());
		$this->assertFalse($empty->names());
		$this->assertSame([], $empty->filter);
	}

	public function testReadingKeepsTheSourceAndFilterAndSwapsTheValue(): void {
		$source = self::source();
		$span   = new ReportValueSpan(source: $source, read: ['filter' => ['status' => 'open'], 'value' => ['field' => 'amount']]);

		$swapped = $span->reading(value: ['dates' => ['later' => 'closedAt', 'earlier' => 'startedAt']]);

		$this->assertNotSame($span, $swapped);
		$this->assertSame($source, $swapped->source);
		$this->assertSame(['status' => 'open'], $swapped->filter);
		$this->assertNull($swapped->field());
		$this->assertSame('amount', $span->field(), 'the original span is unchanged');
	}
}
