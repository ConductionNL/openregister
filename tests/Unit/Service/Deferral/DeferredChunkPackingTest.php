<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Packing deferred entries into job arguments that fit the budget, directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Deferral\DeferredChunkPacking;
use OCA\OpenRegister\Service\Deferral\JobArgumentBudget;
use PHPUnit\Framework\TestCase;

class DeferredChunkPackingTest extends TestCase
{
    private function packing(int $room): DeferredChunkPacking
    {
        return new DeferredChunkPacking(new JobArgumentBudget('Job', $room));
    }

    /**
     * The ids of each chunk's entries.
     *
     * @param DeferredChunkPacking $packing The packing.
     *
     * @return list<list<mixed>>
     */
    private function ids(DeferredChunkPacking $packing): array
    {
        return array_map(static fn (array $chunk): array => array_column($chunk, 'id'), $packing->chunks());
    }

    public function testNothingAddedIsNoChunk(): void
    {
        self::assertSame([], $this->packing(10)->chunks());
    }

    public function testEntriesShareAChunkUpToTheRoomInclusive(): void
    {
        $packing = $this->packing(10);
        $packing->add(['entry' => ['id' => 'a'], 'length' => 4]);
        $packing->add(['entry' => ['id' => 'b'], 'length' => 6]);

        self::assertSame([['a', 'b']], $this->ids($packing));
    }

    public function testAnEntryThatDoesNotFitStartsTheNextChunk(): void
    {
        $packing = $this->packing(10);
        foreach ([['a', 4], ['b', 5], ['c', 2], ['d', 8], ['e', 3]] as [$entry, $length]) {
            $packing->add(['entry' => ['id' => $entry], 'length' => $length]);
        }

        self::assertSame([['a', 'b'], ['c', 'd'], ['e']], $this->ids($packing));
    }

    public function testAnOversizedEntryGetsAChunkOfItsOwn(): void
    {
        $packing = $this->packing(10);
        $packing->add(['entry' => ['id' => 'big'], 'length' => 25]);
        $packing->add(['entry' => ['id' => 'small'], 'length' => 1]);

        self::assertSame([['big'], ['small']], $this->ids($packing));
    }

    public function testReadingChunksDoesNotCloseTheOpenOne(): void
    {
        $packing = $this->packing(10);
        $packing->add(['entry' => ['id' => 'a'], 'length' => 3]);
        self::assertSame([['a']], $this->ids($packing));

        $packing->add(['entry' => ['id' => 'b'], 'length' => 3]);
        self::assertSame([['a', 'b']], $this->ids($packing));
    }
}
