<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use ArrayObject;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue;
use OCA\OpenRegister\Service\Object\QuietWriteScope;
use OCP\BackgroundJob\IJobList;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A quiet write's deferred event stays quiet: its job argument says so, and its inline fallback runs quiet.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
class DeferredEventQueueQuietTest extends TestCase {
	/**
	 * The job arguments added, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $added = [];

	/**
	 * Drop any frame a test left open.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A queue whose job list records the arguments, or fails when asked.
	 *
	 * @param bool $addFails Whether adding the job fails.
	 *
	 * @return DeferredEventQueue
	 */
	private function queue(bool $addFails = false): DeferredEventQueue {
		$jobs = $this->createMock(IJobList::class);
		$jobs->method('add')->willReturnCallback(function (string $job, array $argument) use ($addFails): void {
			if ($addFails === true) {
				throw new RuntimeException('queue down');
			}

			$this->added[] = $argument;
		});

		return new DeferredEventQueue(jobList: $jobs, userSession: $this->createMock(IUserSession::class), logger: new NullLogger());
	}//end queue()

	/**
	 * Spec scenario: a quiet write's deferred event carries `quiet`, queued after the scope has closed.
	 *
	 * @return void
	 */
	public function testAQuietWritesJobCarriesTheFlag(): void {
		$queue = $this->queue();
		(new AfterCommitQueue())->open();
		(new QuietWriteScope())->run(work: fn () => $queue->afterCommit(argument: ['uuid' => 'q-1'], inline: static fn () => null));
		$queue->afterCommit(argument: ['uuid' => 'l-1'], inline: static fn () => null);
		(new AfterCommitQueue())->commit();

		$this->assertCount(2, $this->added);
		$this->assertTrue($this->added[0]['quiet']);
		$this->assertArrayNotHasKey('quiet', $this->added[1]);
	}//end testAQuietWritesJobCarriesTheFlag()

	/**
	 * When the job cannot be queued, a quiet write's inline dispatch still runs quiet.
	 *
	 * @return void
	 */
	public function testTheInlineFallbackOfAQuietWriteRunsQuiet(): void {
		$queue = $this->queue(addFails: true);
		$seen  = new ArrayObject();
		(new AfterCommitQueue())->open();
		(new QuietWriteScope())->run(
			work: fn () => $queue->afterCommit(
				argument: ['uuid' => 'q-1'],
				inline: static function () use ($seen): void {
					$seen[] = (new QuietWriteScope())->isActive();
				}
			)
		);
		$queue->afterCommit(
			argument: ['uuid' => 'l-1'],
			inline: static function () use ($seen): void {
				$seen[] = (new QuietWriteScope())->isActive();
			}
		);
		(new AfterCommitQueue())->commit();

		$this->assertSame(expected: [true, false], actual: $seen->getArrayCopy());
	}//end testTheInlineFallbackOfAQuietWriteRunsQuiet()
}//end class
