<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for FlowResumeState (per node value bags: an empty write
 * forgets, only string keyed bags survive a stored form, nothing is stored
 * for a finished run or an empty state) and FlowStreamEntries::live (only
 * streams that have not ended, keyed by their id).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowStreamEntries;
use PHPUnit\Framework\TestCase;

class FlowResumeStateAndStreamEntriesDirectTest extends TestCase
{
    public function testAStateKeepsOneValueBagPerNode(): void
    {
        $state = new FlowResumeState();
        self::assertTrue($state->isEmpty());

        $state->write('wait', ['until' => '2026-12-07']);
        $state->write('loop', ['index' => 3]);

        self::assertFalse($state->isEmpty());
        self::assertSame(['until' => '2026-12-07'], $state->read('wait'));
        self::assertSame([], $state->read('unknown'));
        self::assertSame(['wait' => ['until' => '2026-12-07'], 'loop' => ['index' => 3]], $state->all());
        self::assertSame($state->all(), $state->jsonSerialize());
    }

    public function testForgettingANodeDropsOnlyItsBag(): void
    {
        $state = new FlowResumeState(['wait' => ['a' => 1], 'loop' => ['b' => 2]]);

        $state->forget('wait');
        $state->forget('never-written');

        self::assertSame(['loop' => ['b' => 2]], $state->all());
    }

    public function testAnEmptyWriteForgetsTheNode(): void
    {
        $state = new FlowResumeState(['wait' => ['a' => 1]]);

        $state->write('wait', []);

        self::assertTrue($state->isEmpty());
    }

    public function testOnlyStringKeyedBagsSurviveTheStoredForm(): void
    {
        $same = new FlowResumeState(['x' => ['y' => 1]]);

        self::assertSame($same, FlowResumeState::fromArray($same));
        self::assertTrue(FlowResumeState::fromArray(null)->isEmpty());
        self::assertTrue(FlowResumeState::fromArray('wait')->isEmpty());
        self::assertSame(
            ['wait' => ['a' => 1], 'empty' => []],
            FlowResumeState::fromArray(['wait' => ['a' => 1], 0 => ['b' => 2], 'scalar' => 'c', 'empty' => []])->all()
        );
    }

    public function testNothingIsStoredForAFinishedRunOrAnEmptyState(): void
    {
        $state = new FlowResumeState(['wait' => ['a' => 1]]);

        self::assertSame(['wait' => ['a' => 1]], $state->storableWhen(true));
        self::assertNull($state->storableWhen(false));
        self::assertNull((new FlowResumeState())->storableWhen(true));
    }

    private static function stream(string $id, string $status, ?string $place = null, ?string $parent = null): FlowStream
    {
        $stream = new FlowStream();
        $stream->setStreamId($id);
        $stream->setOrdinalPath(FlowStream::ROOT_PATH);
        $stream->setParentStreamId($parent);
        $stream->setPlace($place);
        $stream->setStatus($status);
        return $stream;
    }

    public function testOnlyStreamsThatHaveNotEndedAreLive(): void
    {
        $rows = [
            self::stream('s-1', FlowRun::STATUS_RUNNING, 'p-a'),
            self::stream('s-2', FlowRun::STATUS_COMPLETED, 'p-b'),
            self::stream('s-3', FlowRun::STATUS_SUSPENDED, null, 's-1'),
            self::stream('s-4', FlowRun::STATUS_FAILED),
            self::stream('s-5', FlowRun::STATUS_STOPPED),
        ];

        self::assertSame(
            [
                's-1' => ['id' => 's-1', 'path' => FlowStream::ROOT_PATH, 'parent' => null, 'place' => 'p-a', 'status' => 'running'],
                's-3' => ['id' => 's-3', 'path' => FlowStream::ROOT_PATH, 'parent' => 's-1', 'place' => null, 'status' => 'suspended'],
            ],
            (new FlowStreamEntries('run-1'))->live($rows)
        );
        self::assertSame([], (new FlowStreamEntries('run-1'))->live([]));
    }
}
