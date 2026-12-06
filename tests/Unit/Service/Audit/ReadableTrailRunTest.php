<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReadableTrailRun::room directly: how many more entries fit the page.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Audit\ReadableTrailRun;
use PHPUnit\Framework\TestCase;

class ReadableTrailRunTest extends TestCase
{
    public function testRoomShrinksAsResultsArrive(): void
    {
        $run = new ReadableTrailRun(filters: ['object' => 'o-1'], limit: 3, withReads: false, search: '');
        $this->assertSame(3, $run->room());
        $this->assertSame(0, $run->offset);

        $run->results[] = ['id' => 1];
        $run->results[] = ['id' => 2];
        $this->assertSame(1, $run->room());

        $run->results[] = ['id' => 3];
        $this->assertSame(0, $run->room());
    }
}
