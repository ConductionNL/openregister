<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A calculated-metric section: a total is one row under the section's title,
 * a grouped section keeps its listed rows first, and both ask the expression
 * sums for the section's filter, period and grouping.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportExpressionSection::class)]
final class ReportExpressionSectionTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $calls = [];

    private function section(array $answer): ReportExpressionSection
    {
        $sums = $this->createMock(ReportExpressionSum::class);
        $sums->method('grouped')->willReturnCallback(function (ReportSectionSource $source, array $call) use ($answer): array {
            $this->calls[] = $call;
            return $answer;
        });

        return new ReportExpressionSection($sums);
    }

    private function request(array $section): array
    {
        return [
            'section' => $section,
            'filter'  => ['status' => 'open'],
            'source'  => new ReportSectionSource(
                template: ['dataSource' => ['register' => 'hr', 'schema' => 'employees']],
                section: []
            ),
        ];
    }

    public function testATotalIsOneRowUnderTheSectionsTitle(): void
    {
        $data = $this->section(['value' => 37.5])->data($this->request(
            ['type' => 'total', 'title' => 'Commute days', 'expression' => 'daysPerWeek']
        ));

        $this->assertSame(['groups' => [['key' => 'Commute days', 'value' => 37.5]]], $data);
        $this->assertCount(1, $this->calls);
        $this->assertSame(['status' => 'open'], $this->calls[0]['filter']);
        $this->assertSame([], $this->calls[0]['groupBy']);
        $this->assertInstanceOf(ReportObjectExpression::class, $this->calls[0]['args']['expression']);
    }

    public function testATotalWithoutATitleIsCalledTotal(): void
    {
        $data = $this->section(['value' => 4])->data($this->request(['type' => 'total', 'expression' => 'daysPerWeek']));

        $this->assertSame('Total', $data['groups'][0]['key']);
    }

    public function testAGroupedSectionAsksPerGroupAndKeepsItsListedRowsFirst(): void
    {
        $answer = ['groups' => [['key' => 'car', 'value' => 12], ['key' => 'bike', 'value' => 3]]];

        $data = $this->section($answer)->data($this->request(
            ['groupBy' => 'transport', 'rows' => ['bike', 'train'], 'expression' => 'daysPerWeek']
        ));

        $this->assertSame(
            [['key' => 'bike', 'value' => 3], ['key' => 'train', 'value' => 0], ['key' => 'car', 'value' => 12]],
            $data['groups']
        );
        $this->assertSame(['transport'], $this->calls[0]['groupBy']);
        $this->assertSame(['status' => 'open'], $this->calls[0]['filter']);
    }
}
