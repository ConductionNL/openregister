<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PollOptionRow::hash directly: 32 hex characters of the sha256 of poll,
 * text and order; the timestamp plays no part, so the same option re-saved
 * keeps its hash.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\PollOptionRow;
use PHPUnit\Framework\TestCase;

class PollOptionRowTest extends TestCase
{
    public function testHashIsTheFirst32HexOfPollTextAndOrder(): void
    {
        $row = new PollOptionRow(pollId: 9, text: 'Dinsdag', order: 2, timestamp: 1_700_000_000);

        $this->assertSame(substr(hash('sha256', '9-Dinsdag-2'), 0, 32), $row->hash());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $row->hash());
    }

    public function testTimestampDoesNotChangeTheHash(): void
    {
        $first  = new PollOptionRow(pollId: 9, text: 'Dinsdag', order: 2, timestamp: 1);
        $second = new PollOptionRow(pollId: 9, text: 'Dinsdag', order: 2, timestamp: 2);

        $this->assertSame($first->hash(), $second->hash());
    }

    public function testPollTextAndOrderEachChangeTheHash(): void
    {
        $base = (new PollOptionRow(pollId: 9, text: 'Dinsdag', order: 2, timestamp: 1))->hash();

        $this->assertNotSame($base, (new PollOptionRow(pollId: 10, text: 'Dinsdag', order: 2, timestamp: 1))->hash());
        $this->assertNotSame($base, (new PollOptionRow(pollId: 9, text: 'Woensdag', order: 2, timestamp: 1))->hash());
        $this->assertNotSame($base, (new PollOptionRow(pollId: 9, text: 'Dinsdag', order: 3, timestamp: 1))->hash());
    }
}
