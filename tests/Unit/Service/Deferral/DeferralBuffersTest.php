<?php

/**
 * The per-job-class buffers of deferred listener entries: open, dedupe, full, take.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Deferral\DeferralBuffers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeferralBuffers::class)]
final class DeferralBuffersTest extends TestCase {

	public function testABufferIsFullAtItsChunkSizeAndKeepsTheFirstSize(): void {
		$buffers = new DeferralBuffers();
		$buffers->open('JobA', 2);
		$buffers->open('JobA', 50);

		$buffers->add('JobA', ['uuid' => 'a'], null);
		$this->assertFalse($buffers->isFull('JobA'));

		$buffers->add('JobA', ['uuid' => 'b'], null);
		$this->assertTrue($buffers->isFull('JobA'));
	}

	public function testAChunkSizeBelowOneIsOne(): void {
		$buffers = new DeferralBuffers();
		$buffers->open('JobA', 0);
		$buffers->add('JobA', ['uuid' => 'a'], null);

		$this->assertTrue($buffers->isFull('JobA'));
	}

	public function testADedupeKeyIsADuplicateUntilTheBufferIsTaken(): void {
		$buffers = new DeferralBuffers();
		$buffers->open('JobA', 10);

		$this->assertFalse($buffers->isDuplicate('JobA', null));
		$this->assertFalse($buffers->isDuplicate('JobA', null));
		$this->assertFalse($buffers->isDuplicate('JobA', 'obj-1'));
		$this->assertTrue($buffers->isDuplicate('JobA', 'obj-1'));
		$this->assertFalse($buffers->isDuplicate('JobB', 'obj-1'), 'keys are per job class');

		$buffers->add('JobA', ['uuid' => 'obj-1'], null);
		$buffers->take('JobA');

		$this->assertFalse($buffers->isDuplicate('JobA', 'obj-1'), 'a flush forgets the keys');
	}

	public function testTakeHandsOverTheEntriesWithTheirCausesAndEmptiesTheBuffer(): void {
		$buffers = new DeferralBuffers();
		$buffers->open('JobA', 10);
		$buffers->open('JobB', 10);
		$buffers->add('JobA', ['uuid' => 'a'], null);
		$buffers->add('JobA', ['uuid' => 'b'], null);

		$this->assertSame(['JobA', 'JobB'], $buffers->jobClasses());
		$this->assertSame(['entries' => [['uuid' => 'a'], ['uuid' => 'b']], 'causes' => [null, null]], $buffers->take('JobA'));
		$this->assertSame(['entries' => [], 'causes' => []], $buffers->take('JobA'));
		$this->assertSame(['entries' => [], 'causes' => []], $buffers->take('JobNever'));
	}

	public function testAnEmptyTakeKeepsTheDedupeKeys(): void {
		$buffers = new DeferralBuffers();
		$buffers->open('JobA', 10);
		$buffers->isDuplicate('JobA', 'obj-1');

		$buffers->take('JobA');

		$this->assertTrue($buffers->isDuplicate('JobA', 'obj-1'), 'nothing was flushed, so the key still counts');
	}
}
