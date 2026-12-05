<?php

/**
 * AfterCommitQueue: work handed in while a write transaction is open runs after its commit, never after a rollback.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AfterCommitQueue;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Db\AfterCommitQueue
 */
final class AfterCommitQueueTest extends TestCase {

	/**
	 * What ran, in order.
	 *
	 * @var list<string>
	 */
	private array $ran = [];

	protected function setUp(): void {
		parent::setUp();
		AfterCommitQueue::reset();
		$this->ran = [];
	}

	protected function tearDown(): void {
		AfterCommitQueue::reset();
		parent::tearDown();
	}

	private function work(string $name): callable {
		return function () use ($name): void {
			$this->ran[] = $name;
		};
	}

	public function testWorkOutsideATransactionRunsAtOnce(): void {
		AfterCommitQueue::defer($this->work('job'));

		$this->assertSame(['job'], $this->ran);
		$this->assertFalse(AfterCommitQueue::isOpen());
	}

	public function testWorkInsideATransactionWaitsForTheCommit(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('job'));
		$this->assertSame([], $this->ran);

		AfterCommitQueue::commit();

		$this->assertSame(['job'], $this->ran);
		$this->assertFalse(AfterCommitQueue::isOpen());
	}

	public function testWorkOfARolledBackTransactionNeverRuns(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('job'));
		AfterCommitQueue::rollBack();

		$this->assertSame([], $this->ran);
		$this->assertFalse(AfterCommitQueue::isOpen());
	}

	public function testAnInnerCommitHandsItsWorkToTheOuterTransaction(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('outer'));
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('inner'));
		AfterCommitQueue::commit();
		$this->assertSame([], $this->ran);

		AfterCommitQueue::commit();

		$this->assertSame(['outer', 'inner'], $this->ran);
	}

	public function testAnInnerRollbackDropsOnlyItsOwnWork(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('outer'));
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('inner'));
		AfterCommitQueue::rollBack();
		AfterCommitQueue::commit();

		$this->assertSame(['outer'], $this->ran);
	}

	public function testAnOuterRollbackDropsTheWorkOfCommittedInnerTransactions(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::open();
		AfterCommitQueue::defer($this->work('inner'));
		AfterCommitQueue::commit();
		AfterCommitQueue::rollBack();

		$this->assertSame([], $this->ran);
	}

	public function testOneFailingPieceOfWorkDoesNotStopTheRest(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer(static function (): void {
			throw new RuntimeException('first');
		});
		AfterCommitQueue::defer($this->work('second'));

		try {
			AfterCommitQueue::commit();
			$this->fail('The failure must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('first', $e->getMessage());
		}

		$this->assertSame(['second'], $this->ran);
		$this->assertFalse(AfterCommitQueue::isOpen());
	}

	public function testWorkDeferredWhileFlushingRunsAtOnce(): void {
		AfterCommitQueue::open();
		AfterCommitQueue::defer(function (): void {
			$this->ran[] = 'first';
			AfterCommitQueue::defer($this->work('nested'));
		});
		AfterCommitQueue::commit();

		$this->assertSame(['first', 'nested'], $this->ran);
	}
}//end class
