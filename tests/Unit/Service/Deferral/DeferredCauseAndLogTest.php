<?php

/**
 * Unit coverage for DeferredCauseSegments and DeferredEntryLog.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deferral
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\Deferral\DeferredCauseSegments;
use OCA\OpenRegister\Service\Deferral\DeferredEntryLog;
use OCA\OpenRegister\Service\Deferral\JobArgumentBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locks the cause segmentation, the log lines and the server limit lookup.
 */
#[CoversClass(DeferredCauseSegments::class)]
#[CoversClass(DeferredEntryLog::class)]
#[UsesClass(CauseFrame::class)]
#[UsesClass(JobArgumentBudget::class)]
final class DeferredCauseAndLogTest extends TestCase {

	/**
	 * A person's write has no cause frame.
	 *
	 * @return void
	 */
	public function testAPersonsWriteHasNoCause(): void {
		$this->assertNull(DeferredCauseSegments::now());
	}//end testAPersonsWriteHasNoCause()

	/**
	 * Consecutive entries of one cause and run share a segment; any change starts a new one, in order.
	 *
	 * @return void
	 */
	public function testConsecutiveEntriesOfOneCauseShareASegment(): void {
		$flow    = new CauseFrame(cause: 'flow', run: 'r1');
		$sameRun = new CauseFrame(cause: 'flow', run: 'r1');
		$otherRun = new CauseFrame(cause: 'flow', run: 'r2');

		$segments = DeferredCauseSegments::split(
			entries: [['uuid' => 'a'], ['uuid' => 'b'], ['uuid' => 'c'], ['uuid' => 'd'], ['uuid' => 'e']],
			causes: [$flow, $sameRun, $otherRun, null, null]
		);

		$this->assertCount(3, $segments);
		$this->assertSame([['uuid' => 'a'], ['uuid' => 'b']], $segments[0]['entries']);
		$this->assertSame([['uuid' => 'c']], $segments[1]['entries']);
		$this->assertNull($segments[2]['cause']);
		$this->assertSame([['uuid' => 'd'], ['uuid' => 'e']], $segments[2]['entries']);
	}//end testConsecutiveEntriesOfOneCauseShareASegment()

	/**
	 * A cause never joins a person's entry, and the order of entries is kept.
	 *
	 * @return void
	 */
	public function testACauseNeverJoinsAPersonsEntry(): void {
		$flow = new CauseFrame(cause: 'flow', run: 'r1');

		$segments = DeferredCauseSegments::split(entries: [['uuid' => 'a'], ['uuid' => 'b'], ['uuid' => 'c']], causes: [null, $flow, null]);

		$this->assertCount(3, $segments);
		$this->assertSame('b', $segments[1]['entries'][0]['uuid']);
	}//end testACauseNeverJoinsAPersonsEntry()

	/**
	 * Each log line goes to its level with the entry's job class, uuid and limit.
	 *
	 * @return void
	 */
	public function testEachLogLineGoesToItsLevelWithTheEntryFacts(): void {
		$budget = new JobArgumentBudget(jobClass: 'Job\\X', room: 100);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('could not be stored aside'),
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'u1' && $context['error'] === 'boom')
		);
		DeferredEntryLog::asideFailed(logger: $logger, about: ['jobClass' => 'Job\\X', 'uuid' => 'u1'], error: new \RuntimeException('boom'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('stored aside'), $this->callback(static fn (array $c): bool => $c['uuid'] === 's1'));
		DeferredEntryLog::storedAside(logger: $logger, about: ['jobClass' => 'Job\\X', 'uuid' => 's1', 'length' => 9]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('larger than a background job may carry'),
			$this->callback(static fn (array $c): bool => $c['uuid'] === 'u2' && $c['length'] === 500 && $c['limit'] === 4000 && $c['jobClass'] === 'Job\\X')
		);
		DeferredEntryLog::oversized(logger: $logger, fitted: ['entry' => ['uuid' => 'u2'], 'length' => 500], budget: $budget, limit: 4000);

		$entry  = ['uuid' => 'u3'];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('without its previous data'),
			$this->callback(static fn (array $c): bool => $c['uuid'] === 'u3' && $c['length'] === strlen((string)json_encode($entry)) + 1 && $c['limit'] === 32000)
		);
		DeferredEntryLog::oldDataDropped(logger: $logger, entry: $entry, budget: $budget, limit: 32000);
	}//end testEachLogLineGoesToItsLevelWithTheEntryFacts()

	/**
	 * The server's limit constant wins when it is a positive integer, else the fallback.
	 *
	 * @return void
	 */
	public function testTheServerLimitConstantWinsElseTheFallback(): void {
		$this->assertSame(4000, DeferredEntryLog::serverLimit(constantName: 'OR_TEST_NO_SUCH_LIMIT', fallback: 4000));

		define('OR_TEST_LIMIT_OK', 32000);
		define('OR_TEST_LIMIT_ZERO', 0);
		$this->assertSame(32000, DeferredEntryLog::serverLimit(constantName: 'OR_TEST_LIMIT_OK', fallback: 4000));
		$this->assertSame(4000, DeferredEntryLog::serverLimit(constantName: 'OR_TEST_LIMIT_ZERO', fallback: 4000));
	}//end testTheServerLimitConstantWinsElseTheFallback()
}//end class
