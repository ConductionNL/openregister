<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for BulkSaveTimings, the timings of one SaveObjects::saveObjects()
 * call, which no test named: fresh timings are all zero, they keep the start
 * moment and the millisecond figures written into them, and every BulkSaveRun
 * starts with zero timings of its own.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveTimings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveTimings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkSaveRun::class)]
class BulkSaveTimingsTest extends TestCase
{
    public function testFreshTimingsAreAllZero(): void
    {
        $timings = new BulkSaveTimings();

        $this->assertSame(0.0, $timings->startTime);
        $this->assertSame(0.0, $timings->safeguardMs);
        $this->assertSame(0.0, $timings->prepareMs);
    }

    public function testTimingsKeepWhatTheRunWrites(): void
    {
        $timings = new BulkSaveTimings();

        $timings->startTime   = 1796600000.25;
        $timings->safeguardMs = 12.5;
        $timings->prepareMs   = 40.75;

        $this->assertSame(1796600000.25, $timings->startTime);
        $this->assertSame(12.5, $timings->safeguardMs);
        $this->assertSame(40.75, $timings->prepareMs);
    }

    public function testEveryRunStartsWithZeroTimingsOfItsOwn(): void
    {
        $first  = new BulkSaveRun();
        $second = new BulkSaveRun();

        $this->assertInstanceOf(BulkSaveTimings::class, $first->timings);
        $this->assertSame(0.0, $first->timings->startTime);
        $this->assertSame(0.0, $first->timings->safeguardMs);
        $this->assertSame(0.0, $first->timings->prepareMs);

        $first->timings->prepareMs = 9.0;
        $this->assertNotSame($first->timings, $second->timings);
        $this->assertSame(0.0, $second->timings->prepareMs, 'one run\'s timings never leak into another');
    }
}
