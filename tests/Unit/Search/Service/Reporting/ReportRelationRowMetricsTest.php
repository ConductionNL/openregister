<?php

/**
 * ReportRelationRowMetrics: the totals, calculated metrics and series of a section whose filter reads a relation path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationRowMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ReportRelationRowMetrics::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource::class)]
final class ReportRelationRowMetricsTest extends TestCase
{
    /**
     * What the last call asked the groups to read.
     *
     * @var array<string, mixed>
     */
    private array $read = [];

    private function subject(array $rows): ReportRelationRowMetrics
    {
        $groups = $this->createMock(ReportRelationGroups::class);
        $groups->method('filledRows')->willReturnCallback(
            function (ReportSectionSource $source, array $read) use ($rows): array {
                $this->read = $read;
                return $rows;
            }
        );

        return new ReportRelationRowMetrics($groups);
    }

    private function source(): ReportSectionSource
    {
        return new ReportSectionSource(
            template: ['dataSource' => ['register' => 'hr', 'schema' => 'employees']],
            section: []
        );
    }

    private function call(array $section = [], array $extra = []): array
    {
        return ['section' => $section, 'filter' => ['status' => 'open']] + $extra;
    }

    private function rows(): array
    {
        return [
            ['status' => 'open', 'hours' => 4, 'owner.name' => 'Anna'],
            ['status' => 'open', 'hours' => 6, 'owner.name' => 'Zoe'],
            ['status' => 'closed', 'hours' => 10, 'owner.name' => 'Zoe'],
        ];
    }

    public function testTheTotalOfASectionWithoutAMetricCountsEveryRow(): void
    {
        $total = $this->subject($this->rows())->total($this->source(), $this->call());

        $this->assertSame(3, $total);
        $this->assertSame(['status' => 'open'], $this->read['filter']);
        $this->assertNull($this->read['field']);
    }

    public function testTheTotalOfAFieldMetricAggregatesThatFieldOfEveryRow(): void
    {
        $subject = $this->subject($this->rows());

        $this->assertSame(20, $subject->total($this->source(), $this->call(['metric' => 'sum', 'field' => 'hours'])));
        $this->assertSame(10, $subject->total($this->source(), $this->call(['metric' => 'max', 'field' => 'hours'])));
        $this->assertSame(4, $subject->total($this->source(), $this->call(['metric' => 'min', 'field' => 'hours'])));
        $this->assertEqualsWithDelta(6.6667, $subject->total($this->source(), $this->call(['metric' => 'avg', 'field' => 'hours'])), 0.001);
        $this->assertSame('hours', $this->read['field']);
    }

    public function testTheTotalOfAnAverageOverNoNumbersIsNull(): void
    {
        $total = $this->subject([['status' => 'open']])->total($this->source(), $this->call(['metric' => 'avg', 'field' => 'hours']));

        $this->assertNull($total);
    }

    public function testAFieldMetricWithoutAPlainFieldIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->subject($this->rows())->total($this->source(), $this->call(['metric' => 'sum', 'field' => 'owner.name']));
    }

    public function testACalculatedMetricKeepsOnlyTheRowsThatMeetTheCondition(): void
    {
        $value = $this->subject($this->rows())->metricValue(
            $this->source(),
            $this->call(['expression' => "COUNT(status='open') / COUNT(*) * 100"])
        );

        $this->assertEqualsWithDelta(66.6667, $value, 0.001);
    }

    public function testACalculatedMetricReadsTheFieldsItsCallsNeed(): void
    {
        $this->subject($this->rows())->metricValue(
            $this->source(),
            $this->call(['expression' => "SUM(hours, status='open')"])
        );

        $this->assertSame(['hours', 'status'], $this->read['paths']);
    }

    public function testACalculatedMetricOverNoNumbersHasNoValue(): void
    {
        $value = $this->subject([['status' => 'open']])->metricValue(
            $this->source(),
            $this->call(['expression' => 'AVG(hours)'])
        );

        $this->assertNull($value);
    }

    public function testACalculatedMetricRefusesAMetricOutsideTheRelationSet(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->subject($this->rows())->metricValue($this->source(), $this->call(['expression' => 'COUNT_DISTINCT(status)']));
    }

    public function testTheGroupsOfACalculatedMetricAreSortedWithTheUnknownGroupLast(): void
    {
        $rows = $this->rows();
        $rows[] = ['status' => 'open', 'hours' => 2, 'owner.name' => ''];

        $groups = $this->subject($rows)->metricGroups(
            $this->source(),
            $this->call(['groupBy' => 'owner.name', 'expression' => "SUM(hours, status='open')"])
        );

        $this->assertEquals(
            [
                ['key' => 'Anna', 'value' => 4],
                ['key' => 'Zoe', 'value' => 6],
                ['key' => ReportRelationGroups::UNKNOWN, 'value' => 2],
            ],
            $groups
        );
    }

    public function testASeriesCountsTheRowsPerPeriodOfTheirDate(): void
    {
        $rows = [
            ['created' => '2026-03-02T10:00:00+00:00'],
            ['created' => '2026-03-20T10:00:00+00:00'],
            ['created' => '2026-04-01T10:00:00+00:00'],
            ['created' => ''],
            ['other' => 'x'],
        ];

        $counts = $this->subject($rows)->seriesCounts($this->source(), $this->call() + ['dateField' => 'created', 'gap' => 'month']);

        $this->assertSame(['2026-03' => 2, '2026-04' => 1], $counts);
        $this->assertSame('created', $this->read['field']);
    }

    public function testASeriesOverARelationDateReadsNoPlainDateField(): void
    {
        $this->subject([])->seriesCounts($this->source(), $this->call() + ['dateField' => 'owner.joined', 'gap' => 'day']);

        $this->assertNull($this->read['field']);
    }
}
