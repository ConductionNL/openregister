<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The combined dashboard panels read: the activity window and the date range
 * of the audit action chart, with no dates by default.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Controller\Support\DashboardPanelRequest;
use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardPeriod;
use OCA\OpenRegister\Search\Service\DashboardScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DashboardPanelRequest::class)]
#[UsesClass(ActivityWindow::class)]
#[UsesClass(DashboardScope::class)]
#[UsesClass(DashboardPeriod::class)]
class DashboardPanelRequestTest extends TestCase
{
    public function testItCarriesTheWindowAndNoDatesByDefault(): void
    {
        $window  = (new DashboardScope(registerId: 1, schemaId: 2))->mostActive(limit: 5, hours: 48);
        $request = new DashboardPanelRequest(window: $window);

        self::assertSame($window, $request->window);
        self::assertSame([null, null], [$request->from, $request->till]);
    }

    public function testItCarriesTheDateRange(): void
    {
        $request = new DashboardPanelRequest(
            window: new ActivityWindow(scope: new DashboardScope()),
            from: '2026-01-01',
            till: '2026-01-31'
        );

        self::assertSame(['2026-01-01', '2026-01-31'], [$request->from, $request->till]);
        self::assertSame([10, 24], [$request->window->limit, $request->window->hours]);
    }

    public function testThePeriodIsTheScopeOverTheParsedDatesWithAnAbsentBoundOpen(): void
    {
        $scope  = new DashboardScope(registerId: 3);
        $period = (new DashboardPanelRequest(window: new ActivityWindow(scope: $scope), from: '2026-01-01'))->period();

        self::assertSame($scope, $period->scope);
        self::assertSame('2026-01-01', $period->from?->format('Y-m-d'));
        self::assertNull($period->till);
    }
}
