<?php

/**
 * Unit tests for FlowStreamEntries::closure(): the closure the commit writes for a halted stream.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-independent-branches-of-one-run-must-advance-independently
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowStream;
use OCA\OpenRegister\Service\Flow\FlowStreamEntries;
use OCA\OpenRegister\Service\Flow\FlowStreamHalt;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowStreamEntries::closure().
 */
final class FlowStreamEntriesClosureTest extends TestCase {
	public function testAClosureCarriesTheStreamsPlaceTheStatusTheReleaseAndTheReason(): void {
		$entries = ['s1' => ['path' => '0.1', 'parent' => 's0', 'place' => 'review']];
		$halt    = (new FlowStreamHalt(streamId: 's1', claimed: ['review'], enabled: true))->because(reason: 'step failed');

		$closure = (new FlowStreamEntries(runUuid: 'r1'))->closure(entries: $entries, halt: $halt, owner: 'pass-7', status: FlowRun::STATUS_FAILED);

		self::assertSame('s1', $closure->stream->streamId);
		self::assertSame('0.1', $closure->stream->path);
		self::assertSame('s0', $closure->stream->parent);
		self::assertSame('review', $closure->stream->place);
		self::assertSame(FlowRun::STATUS_FAILED, $closure->status);
		self::assertSame(['review'], $closure->release->claimedPlaces);
		self::assertSame('pass-7', $closure->release->owner);
		self::assertTrue($closure->release->enabled);
		self::assertSame('step failed', $closure->error());
	}

	public function testAStreamTheEntriesDoNotHoldClosesOnTheRootPathWithoutAReason(): void {
		$halt = new FlowStreamHalt(streamId: 'gone', claimed: [], enabled: false);

		$closure = (new FlowStreamEntries(runUuid: 'r1'))->closure(entries: [], halt: $halt, owner: 'pass-1', status: FlowRun::STATUS_SUSPENDED);

		self::assertSame(FlowStream::ROOT_PATH, $closure->stream->path);
		self::assertNull($closure->stream->place);
		self::assertSame(FlowRun::STATUS_SUSPENDED, $closure->status);
		self::assertSame([], $closure->release->claimedPlaces);
		self::assertFalse($closure->release->enabled);
		self::assertNull($closure->error());
	}
}//end class
