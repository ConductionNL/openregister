<?php

/**
 * Unit tests for ScheduledMessageSweep: due messages are claimed with a
 * compare-and-set and sent once; cancelled, held and spent ones are not.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessageDeliveryInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ClaimAttempt;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageAudit;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessagePolicy;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStoreInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageSweep;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageDispatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use OCA\OpenRegister\Service\Integration\Providers\ScheduledMessageDelivery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageSweep::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessagePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ClaimAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\Providers\ScheduledMessageDelivery::class)]
class ScheduledMessageSweepTest extends TestCase {

	private const NOW = '2026-11-16T08:00:00+00:00';

	/**
	 * What the dispatcher was asked to send.
	 *
	 * @var array<int, array{source: string, path: string, body: array<mixed>}>
	 */
	private array $dispatched = [];

	/**
	 * An in-memory store that honours the compare-and-set.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored rows.
	 *
	 * @return ScheduledMessageStoreInterface&object{rows: array<string, array<string, mixed>>}
	 */
	private function store(array $rows): ScheduledMessageStoreInterface {
		return new class ($rows) implements ScheduledMessageStoreInterface {
			/**
			 * @var array<string, array<string, mixed>>
			 */
			public array $rows = [];

			/**
			 * Rows a stale reader holds, served instead of the current ones.
			 *
			 * @var array<int, array<string, mixed>>|null
			 */
			public ?array $snapshot = null;

			public function __construct(array $rows) {
				foreach ($rows as $row) {
					$this->rows[(string)$row['id']] = $row;
				}
			}

			public function open(int $limit): array {
				$rows = ($this->snapshot ?? array_values($this->rows));
				return array_slice(array_values(array_filter($rows, static fn (array $r): bool => in_array(($r['state'] ?? 'pending'), ['pending', 'claimed'], true))), 0, $limit);
			}

			public function compareAndSet(array $expect, array $set): bool {
				$row = ($this->rows[$expect['id']] ?? null);
				if ($row === null || ($row['state'] ?? 'pending') !== $expect['state'] || (int)($row['attempts'] ?? 0) !== $expect['attempts']) {
					return false;
				}

				$this->rows[$expect['id']] = array_merge($row, $set);
				return true;
			}

			public function record(string $id, array $fields): void {
				$this->rows[$id] = array_merge($this->rows[$id], $fields);
			}

			public function insert(array $message): string {
				$id = (string)(count($this->rows) + 1);
				$this->rows[$id] = $message + ['id' => $id, 'state' => 'pending', 'attempts' => 0];
				return $id;
			}

			public function forObject(string $objectUuid, int $limit): array {
				return array_slice(array_values(array_filter($this->rows, static fn (array $r): bool => ($r['objectUuid'] ?? '') === $objectUuid)), 0, $limit);
			}

			public function find(string $id): ?array {
				return ($this->rows[$id] ?? null);
			}
		};
	}//end store()

	/**
	 * The delivery over a dispatcher answering as given, recording each call.
	 *
	 * @param array<string, mixed>|RuntimeException $answer What it answers or throws.
	 *
	 * @return ScheduledMessageDeliveryInterface
	 */
	private function dispatcher(array|RuntimeException $answer): ScheduledMessageDeliveryInterface {
		$dispatcher = $this->createMock(MessageDispatcherInterface::class);
		$dispatcher->method('dispatch')->willReturnCallback(function (string $source, OutboundMessage $message) use ($answer): array {
			$this->dispatched[] = ['source' => $source, 'path' => $message->path, 'body' => $message->body];
			if ($answer instanceof RuntimeException) {
				throw $answer;
			}

			return $answer;
		});

		return new ScheduledMessageDelivery(dispatcher: $dispatcher);
	}//end dispatcher()

	private function attemptCall(string $worker = 'w1'): ClaimAttempt {
		return new ClaimAttempt(worker: $worker, at: new DateTimeImmutable(self::NOW));
	}//end attemptCall()

	private static function row(array $extra = []): array {
		return $extra + [
			'id' => '1',
			'state' => 'pending',
			'attempts' => 0,
			'sendAt' => '2026-11-16T07:59:00+00:00',
			'source' => 'twilio-sms',
			'path' => 'Messages.json',
			'body' => ['To' => '+31600000000', 'Body' => 'Uw afspraak'],
			'headers' => [],
			'messageId' => '<m1@or>',
		];
	}//end row()

	public function testADueMessageIsSentOnceAndRecorded(): void {
		$store = $this->store([self::row()]);
		$sweep = new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent', 'response' => ['sid' => 'SM1']]));

		$this->assertSame(['sent' => 1, 'failed' => 0, 'skipped' => 0], $sweep->run($this->attemptCall()));
		$this->assertSame([['source' => 'twilio-sms', 'path' => 'Messages.json', 'body' => ['To' => '+31600000000', 'Body' => 'Uw afspraak']]], $this->dispatched);
		$this->assertSame('sent', $store->rows['1']['state']);
		$this->assertSame(1, $store->rows['1']['attempts']);
		$this->assertSame('<m1@or>', $store->rows['1']['messageId']);
		$this->assertSame(['sid' => 'SM1'], $store->rows['1']['response']);

		$this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 0], $sweep->run($this->attemptCall()), 'a sent message is not opened again');
		$this->assertCount(1, $this->dispatched);
	}

	public function testTwoPassesReadingTheSameRowSendOnce(): void {
		$store = $this->store([self::row()]);
		$store->snapshot = [self::row()];
		$dispatcher = $this->dispatcher(['status' => 'sent', 'response' => []]);

		$first  = (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $dispatcher))->run($this->attemptCall('w1'));
		$second = (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $dispatcher))->run($this->attemptCall('w2'));

		$this->assertSame(1, $first['sent']);
		$this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 1], $second, 'the stale reader loses the compare-and-set');
		$this->assertCount(1, $this->dispatched);
	}

	public function testNotYetDueCancelledAndHeldMessagesAreSkipped(): void {
		$store = $this->store([
			self::row(['id' => '1', 'sendAt' => '2026-11-16T09:00:00+00:00']),
			self::row(['id' => '2', 'state' => 'cancelled']),
			self::row(['id' => '3', 'state' => 'claimed', 'attempts' => 1, 'claimedAt' => '2026-11-16T07:58:00+00:00']),
			self::row(['id' => '4', 'sendAt' => 'next monday-ish']),
		]);

		$tally = (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent'])))->run($this->attemptCall());

		$this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 3], $tally, 'the cancelled row is never opened');
		$this->assertSame([], $this->dispatched);
	}

	public function testAStaleClaimIsTakenOver(): void {
		$store = $this->store([self::row(['state' => 'claimed', 'attempts' => 1, 'claimedBy' => 'dead', 'claimedAt' => '2026-11-16T07:00:00+00:00'])]);

		$tally = (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent'])))->run($this->attemptCall('w2'));

		$this->assertSame(1, $tally['sent']);
		$this->assertSame('w2', $store->rows['1']['claimedBy']);
		$this->assertSame(2, $store->rows['1']['attempts']);
	}

	public function testADegradedSendGoesBackToPendingWithItsCause(): void {
		$store = $this->store([self::row()]);

		$tally = (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['unavailable' => true, 'cause' => 'upstream-service-down'])))->run($this->attemptCall());

		$this->assertSame(['sent' => 0, 'failed' => 1, 'skipped' => 0], $tally);
		$this->assertSame('pending', $store->rows['1']['state']);
		$this->assertSame('upstream-service-down', $store->rows['1']['lastError']);
		$this->assertSame(1, $store->rows['1']['attempts']);
	}

	public function testTheLastAttemptIsParkedNotRetried(): void {
		$store = $this->store([self::row(['attempts' => ScheduledMessagePolicy::MAX_ATTEMPTS - 1])]);

		(new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(new RuntimeException('smtp down'))))->run($this->attemptCall());

		$this->assertSame('parked', $store->rows['1']['state']);
		$this->assertSame('dispatch failed', $store->rows['1']['lastError']);
		$this->assertSame(['sent' => 0, 'failed' => 0, 'skipped' => 0], (new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent'])))->run($this->attemptCall()));
	}

	public function testOnePassTakesAtMostTheSweepLimit(): void {
		$rows = [];
		for ($i = 1; $i <= ScheduledMessagePolicy::SWEEP_LIMIT + 5; $i++) {
			$rows[] = self::row(['id' => (string)$i]);
		}

		$tally = (new ScheduledMessageSweep($this->store($rows), new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent'])))->run($this->attemptCall());

		$this->assertSame(ScheduledMessagePolicy::SWEEP_LIMIT, $tally['sent']);
	}

	/**
	 * A sent message is recorded on its object with the Message-ID the
	 * channel answered with, which wins over one stored with the message.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function testASentMessageIsAuditedWithTheChannelsMessageId(): void {
		$store = $this->store([self::row(['objectUuid' => 'case-1'])]);
		$audit = $this->createMock(ScheduledMessageAudit::class);
		$audit->expects($this->once())->method('sent')
			->with($this->callback(static fn (array $m): bool => $m['id'] === '1' && $m['objectUuid'] === 'case-1' && $m['messageId'] === '<new@or>'));
		$audit->expects($this->never())->method('failed');

		(new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['status' => 'sent', 'messageId' => '<new@or>']), $audit))->run($this->attemptCall());

		$this->assertSame('<new@or>', $store->rows['1']['messageId']);
	}

	/**
	 * A failed send is recorded on its object with what was written for it:
	 * back to pending while attempts remain, parked on the last one.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	public function testAFailedSendIsAuditedWithItsOutcome(): void {
		$store = $this->store([self::row(['id' => '1', 'objectUuid' => 'case-1']), self::row(['id' => '2', 'objectUuid' => 'case-1', 'attempts' => 4])]);
		$outcomes = [];
		$audit = $this->createMock(ScheduledMessageAudit::class);
		$audit->expects($this->never())->method('sent');
		$audit->expects($this->exactly(2))->method('failed')->willReturnCallback(
			static function (array $message, array $outcome) use (&$outcomes): void {
				$outcomes[$message['id']] = [$message['attempts'], $outcome['state'], $outcome['lastError']];
			}
		);

		(new ScheduledMessageSweep($store, new ScheduledMessagePolicy(), $this->dispatcher(['unavailable' => true, 'cause' => 'upstream_service_down']), $audit))->run($this->attemptCall());

		$this->assertSame(['1' => [1, 'pending', 'upstream_service_down'], '2' => [5, 'parked', 'upstream_service_down']], $outcomes);
	}
}
