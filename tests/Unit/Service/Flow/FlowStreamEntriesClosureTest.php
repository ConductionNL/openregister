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

		self::assertSame(expected: 's1', actual: $closure->stream->streamId);
		self::assertSame(expected: '0.1', actual: $closure->stream->path);
		self::assertSame(expected: 's0', actual: $closure->stream->parent);
		self::assertSame(expected: 'review', actual: $closure->stream->place);
		self::assertSame(expected: FlowRun::STATUS_FAILED, actual: $closure->status);
		self::assertSame(expected: ['review'], actual: $closure->release->claimedPlaces);
		self::assertSame(expected: 'pass-7', actual: $closure->release->owner);
		self::assertTrue(condition: $closure->release->enabled);
		self::assertSame(expected: 'step failed', actual: $closure->error());
	}

	public function testAStreamTheEntriesDoNotHoldClosesOnTheRootPathWithoutAReason(): void {
		$halt = new FlowStreamHalt(streamId: 'gone', claimed: [], enabled: false);

		$closure = (new FlowStreamEntries(runUuid: 'r1'))->closure(entries: [], halt: $halt, owner: 'pass-1', status: FlowRun::STATUS_SUSPENDED);

		self::assertSame(expected: FlowStream::ROOT_PATH, actual: $closure->stream->path);
		self::assertNull(actual: $closure->stream->place);
		self::assertSame(expected: FlowRun::STATUS_SUSPENDED, actual: $closure->status);
		self::assertSame(expected: [], actual: $closure->release->claimedPlaces);
		self::assertFalse(condition: $closure->release->enabled);
		self::assertNull(actual: $closure->error());
	}
}//end class
