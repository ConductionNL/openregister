<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard analytics query parameters: read like the framework binds an
 * action argument (the carried value cast to its type, else the default).
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Controller\Support\DashboardQuery;
use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DashboardQuery::class)]
#[UsesClass(ActivityWindow::class)]
#[UsesClass(DashboardScope::class)]
class DashboardQueryTest extends TestCase
{
    /**
     * @param array<string, mixed> $params The carried query parameters.
     */
    private function query(array $params): DashboardQuery
    {
        $request = $this->createMock(IRequest::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => array_key_exists($name, $params) ? $params[$name] : $default
        );

        return new DashboardQuery(request: $request);
    }

    public function testWithoutParametersEverythingIsUnscopedWithTheDefaults(): void
    {
        $query = $this->query([]);

        self::assertEquals(new ActivityWindow(new DashboardScope(), 10, 24), $query->window());
        self::assertSame(24, $query->hours());
        self::assertSame([null, null, null], [$query->text('from'), $query->text('till'), $query->text('panels')]);
    }

    public function testCarriedValuesAreCastToTheirType(): void
    {
        $query = $this->query(['registerId' => '3', 'schemaId' => '4', 'limit' => '5', 'hours' => '6', 'from' => '2026-01-01']);

        self::assertEquals(new ActivityWindow(new DashboardScope(registerId: 3, schemaId: 4), 5, 6), $query->window());
        self::assertSame(6, $query->hours());
        self::assertSame('2026-01-01', $query->text('from'));
    }

    public function testAnEmptyNumberReadsAsZeroAndAnExplicitNullAsAbsent(): void
    {
        $query = $this->query(['registerId' => '', 'hours' => null]);

        self::assertSame(0, $query->scope()->registerId);
        self::assertNull($query->hours());
    }
}
