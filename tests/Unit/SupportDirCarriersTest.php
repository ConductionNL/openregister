<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the classes in `Support/` folders outside lib/Support,
 * and the shared Twig filter list, that no test named. A report render
 * request and a subscription migration keep what they were given,
 * read-only; a scheduled render pass starts with nothing rendered or
 * skipped. The Twig filters both sandboxes share (computed fields and
 * authentication templates) are listed once each and hold none of the
 * filters that take a callable or reach outside the template (`filter`,
 * `map`, `reduce`, `sort`, `raw`, `source`, `include`), so neither sandbox
 * gains a way to run code through the shared list.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Error;
use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\TwigSandboxFilters;
use OCA\OpenRegister\Repair\Support\SubscriptionMigrationRun;
use OCA\OpenRegister\Search\BackgroundJob\Support\ScheduledRenderPassRun;
use OCA\OpenRegister\Search\Controller\Support\ReportRenderRequest;
use PHPUnit\Framework\TestCase;
use stdClass;

class SupportDirCarriersTest extends TestCase
{
    public function testAReportRenderRequestKeepsItsReportAndFormat(): void
    {
        $request = new ReportRenderRequest(identifier: 'monthly-cases', format: 'pdf');

        $this->assertSame('monthly-cases', $request->identifier);
        $this->assertSame('pdf', $request->format);

        $this->expectException(Error::class);
        $request->format = 'csv';
    }

    public function testASubscriptionMigrationKeepsItsCollaborators(): void
    {
        $prefs  = $this->createStub(NotificationPreferencesInterface::class);
        $mapper = new stdClass();
        $run    = new SubscriptionMigrationRun(prefs: $prefs, schemaMapper: $mapper);

        $this->assertSame($prefs, $run->prefs);
        $this->assertSame($mapper, $run->schemaMapper);

        $this->expectException(Error::class);
        $run->schemaMapper = null;
    }

    public function testAScheduledRenderPassStartsWithNothingRenderedOrSkipped(): void
    {
        $now  = new DateTime('2026-12-06 05:00:00');
        $pass = new ScheduledRenderPassRun(now: $now);

        $this->assertSame($now, $pass->now);
        $this->assertSame(0, $pass->rendered);
        $this->assertSame(0, $pass->skipped);

        $pass->rendered++;
        $pass->skipped += 2;
        $this->assertSame(1, $pass->rendered);
        $this->assertSame(2, $pass->skipped);
    }

    public function testTheSharedTwigFiltersAreListedOnceEach(): void
    {
        $this->assertSame(TwigSandboxFilters::COMMON, array_values(array_unique(TwigSandboxFilters::COMMON)));
        $this->assertContainsOnly('string', TwigSandboxFilters::COMMON);
        $this->assertContains('date', TwigSandboxFilters::COMMON);
        $this->assertContains('default', TwigSandboxFilters::COMMON);
    }

    public function testTheSharedTwigFiltersHoldNoFilterThatRunsCodeOrReachesOut(): void
    {
        foreach (['filter', 'map', 'reduce', 'sort', 'raw', 'source', 'include'] as $dangerous) {
            $this->assertNotContains($dangerous, TwigSandboxFilters::COMMON, $dangerous . ' must not be shared');
        }
    }
}
