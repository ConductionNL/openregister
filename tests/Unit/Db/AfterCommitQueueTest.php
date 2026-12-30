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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AfterCommitQueueTest extends TestCase {

	/**
	 * What ran, in order.
	 *
	 * @var list<string>
	 */
	private array $ran = [];

	protected function setUp(): void {
		parent::setUp();
		(new AfterCommitQueue())->reset();
		$this->ran = [];
	}

	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}

	private function work(string $name): callable {
		return function () use ($name): void {
			$this->ran[] = $name;
		};
	}

	public function testWorkOutsideATransactionRunsAtOnce(): void {
		(new AfterCommitQueue())->defer($this->work('job'));

		$this->assertSame(['job'], $this->ran);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testWorkInsideATransactionWaitsForTheCommit(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('job'));
		$this->assertSame([], $this->ran);

		(new AfterCommitQueue())->commit();

		$this->assertSame(['job'], $this->ran);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testWorkOfARolledBackTransactionNeverRuns(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('job'));
		(new AfterCommitQueue())->rollBack();

		$this->assertSame([], $this->ran);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testAnInnerCommitHandsItsWorkToTheOuterTransaction(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('outer'));
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('inner'));
		(new AfterCommitQueue())->commit();
		$this->assertSame([], $this->ran);

		(new AfterCommitQueue())->commit();

		$this->assertSame(['outer', 'inner'], $this->ran);
	}

	public function testAnInnerRollbackDropsOnlyItsOwnWork(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('outer'));
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('inner'));
		(new AfterCommitQueue())->rollBack();
		(new AfterCommitQueue())->commit();

		$this->assertSame(['outer'], $this->ran);
	}

	public function testAnOuterRollbackDropsTheWorkOfCommittedInnerTransactions(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('inner'));
		(new AfterCommitQueue())->commit();
		(new AfterCommitQueue())->rollBack();

		$this->assertSame([], $this->ran);
	}

	public function testOneFailingPieceOfWorkDoesNotStopTheRest(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer(static function (): void {
			throw new RuntimeException('first');
		});
		(new AfterCommitQueue())->defer($this->work('second'));

		try {
			(new AfterCommitQueue())->commit();
			$this->fail('The failure must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('first', $e->getMessage());
		}

		$this->assertSame(['second'], $this->ran);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testWorkDeferredWhileFlushingRunsAtOnce(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer(function (): void {
			$this->ran[] = 'first';
			(new AfterCommitQueue())->defer($this->work('nested'));
		});
		(new AfterCommitQueue())->commit();

		$this->assertSame(['first', 'nested'], $this->ran);
	}
	/**
	 * Settled work survives the rollback that drops deferred work (a write held for approval).
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 *
	 * @return void
	 */
	public function testSettledWorkRunsAfterTheOutermostRollback(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->defer($this->work('job'));
		(new AfterCommitQueue())->afterSettle($this->work('pending change'));
		$this->assertSame([], $this->ran);

		(new AfterCommitQueue())->rollBack();

		$this->assertSame(['pending change'], $this->ran);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	/**
	 * An inner rollback hands settled work to the enclosing frame, which runs it on its own end.
	 *
	 * @return void
	 */
	public function testSettledWorkWaitsForTheOutermostFrame(): void {
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->afterSettle($this->work('pending change'));
		(new AfterCommitQueue())->rollBack();
		$this->assertSame([], $this->ran);

		(new AfterCommitQueue())->commit();

		$this->assertSame(['pending change'], $this->ran);
	}

	/**
	 * Settled work runs after a commit too, after the deferred work, and at once outside a frame.
	 *
	 * @return void
	 */
	public function testSettledWorkRunsOnCommitAndOutsideAFrame(): void {
		(new AfterCommitQueue())->afterSettle($this->work('now'));
		$this->assertSame(['now'], $this->ran);

		(new AfterCommitQueue())->open();
		(new AfterCommitQueue())->afterSettle($this->work('settled'));
		(new AfterCommitQueue())->defer($this->work('job'));
		(new AfterCommitQueue())->commit();

		$this->assertSame(['now', 'job', 'settled'], $this->ran);
	}
}//end class
