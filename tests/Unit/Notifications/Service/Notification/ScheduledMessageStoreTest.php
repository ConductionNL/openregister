<?php

/**
 * Unit tests for ScheduledMessageStore: the claim compares id, state and
 * attempts and reports whether it wrote; rows come back in the policy's shape.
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

use OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStore;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Notifications\Service\Notification\ScheduledMessageStore
 */
class ScheduledMessageStoreTest extends TestCase {

	/**
	 * The conditions the query was given, in order.
	 *
	 * @var array<int, string>
	 */
	private array $where = [];

	/**
	 * The columns set, column => value.
	 *
	 * @var array<string, mixed>
	 */
	private array $set = [];

	/**
	 * A store over a query builder that records what it was asked.
	 *
	 * @param int                              $affected What executeStatement answers.
	 * @param array<int, array<string, mixed>> $rows     What executeQuery yields.
	 *
	 * @return ScheduledMessageStore
	 */
	private function store(int $affected = 1, array $rows = []): ScheduledMessageStore {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(static fn ($column, $value): string => $column . '=' . $value);
		$expr->method('in')->willReturnCallback(static fn ($column, $value): string => $column . ' in ' . $value);

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn ($value): string => is_array($value) ? implode('|', $value) : (string)$value);
		foreach (['select', 'from', 'update', 'orderBy', 'setMaxResults', 'insert'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('setValue')->willReturnCallback(function (string $column, $value) use ($qb): IQueryBuilder {
			$this->set[$column] = $value;
			return $qb;
		});
		$qb->method('getLastInsertId')->willReturn(41);

		$qb->method('where')->willReturnCallback(function (string $condition) use ($qb): IQueryBuilder {
			$this->where[] = $condition;
			return $qb;
		});
		$qb->method('andWhere')->willReturnCallback(function (string $condition) use ($qb): IQueryBuilder {
			$this->where[] = $condition;
			return $qb;
		});
		$qb->method('set')->willReturnCallback(function (string $column, $value) use ($qb): IQueryBuilder {
			$this->set[$column] = $value;
			return $qb;
		});
		$qb->method('executeStatement')->willReturn($affected);
		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...array_merge($rows, [false]));
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new ScheduledMessageStore($db);
	}//end store()

	public function testTheClaimComparesIdStateAndAttempts(): void {
		$won = $this->store(1)->compareAndSet(
			['id' => '7', 'state' => 'pending', 'attempts' => 2],
			['state' => 'claimed', 'attempts' => 3, 'claimedBy' => 'w1', 'claimedAt' => '2026-11-16T08:00:00+00:00']
		);

		$this->assertTrue($won);
		$this->assertSame(['id=7', 'state=pending', 'attempts=2'], $this->where);
		$this->assertSame('claimed', $this->set['state']);
		$this->assertSame('3', $this->set['attempts']);
		$this->assertSame('w1', $this->set['claimed_by']);
		$this->assertArrayHasKey('updated', $this->set);
	}

	public function testAClaimThatChangedNoRowIsLost(): void {
		$this->assertFalse($this->store(0)->compareAndSet(['id' => '7', 'state' => 'pending', 'attempts' => 2], ['state' => 'claimed']));
	}

	public function testAnOutcomeWritesOnlyKnownColumnsAndEncodesTheResponse(): void {
		$this->store()->record('7', ['state' => 'sent', 'messageId' => '<m@or>', 'lastError' => '', 'response' => ['sid' => 'SM1'], 'object' => 'ignored']);

		$this->assertSame(['id=7'], $this->where);
		$this->assertSame('sent', $this->set['state']);
		$this->assertSame('<m@or>', $this->set['message_id']);
		$this->assertSame('', $this->set['last_error']);
		$this->assertSame('{"sid":"SM1"}', $this->set['response']);
		$this->assertArrayNotHasKey('object', $this->set);
	}

	public function testOpenRowsComeBackInThePolicysShape(): void {
		$rows = $this->store(1, [[
			'id' => 7, 'state' => 'claimed', 'attempts' => '2', 'send_at' => '2026-11-16T08:00:00+00:00', 'claimed_at' => '2026-11-16T08:00:05+00:00',
			'source' => 'twilio-sms', 'path' => 'Messages.json', 'body' => '{"Body":"Hi"}', 'headers' => 'not json', 'message_id' => null,
			'channel' => 'sms', 'object_uuid' => 'obj-1',
		]])->open(50);

		$this->assertSame([[
			'id' => '7', 'state' => 'claimed', 'attempts' => 2, 'sendAt' => '2026-11-16T08:00:00+00:00', 'claimedAt' => '2026-11-16T08:00:05+00:00',
			'source' => 'twilio-sms', 'path' => 'Messages.json', 'body' => ['Body' => 'Hi'], 'headers' => [], 'messageId' => '',
			'channel' => 'sms', 'objectUuid' => 'obj-1',
		]], $rows);
		$this->assertSame(['state in pending|claimed'], $this->where);
	}
	public function testAScheduledMessageIsInsertedPendingWithItsBinding(): void {
		$id = $this->store()->insert([
			'channel' => 'sms', 'source' => 'twilio-sms', 'path' => 'Messages.json', 'body' => ['Body' => 'Hi'], 'headers' => [],
			'objectUuid' => 'case-1', 'author' => 'handler', 'sendAt' => '2026-11-16T07:00:00+00:00',
		]);

		$this->assertSame('41', $id);
		$this->assertSame(
			['sms', 'twilio-sms', 'Messages.json', '{"Body":"Hi"}', '[]', 'case-1', 'handler', '2026-11-16T07:00:00+00:00', 'pending', '0'],
			[
				$this->set['channel'], $this->set['source'], $this->set['path'], $this->set['body'], $this->set['headers'],
				$this->set['object_uuid'], $this->set['author'], $this->set['send_at'], $this->set['state'], $this->set['attempts'],
			]
		);
		$this->assertArrayHasKey('created', $this->set);
	}

	public function testAnUnboundMessageWithoutPartsIsStoredWithItsDefaultsAndOneTimestamp(): void {
		$this->store()->insert(['channel' => 'email']);

		$this->assertSame(
			['email', '', '', '[]', '[]', '', '', '', 'pending'],
			[
				$this->set['channel'], $this->set['source'], $this->set['path'], $this->set['body'], $this->set['headers'],
				$this->set['object_uuid'], $this->set['author'], $this->set['send_at'], $this->set['state'],
			]
		);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$this->set['created']);
		$this->assertSame($this->set['created'], $this->set['updated']);
	}

	public function testAnObjectsMessagesComeBackWithTheirBindingAndOutcome(): void {
		$rows = $this->store(1, [[
			'id' => 9, 'channel' => 'whatsapp', 'state' => 'parked', 'attempts' => 5, 'send_at' => '2026-11-16T07:00:00+00:00',
			'object_uuid' => 'case-1', 'author' => 'handler', 'last_error' => 'refused', 'body' => '{}', 'headers' => '{}',
		]])->forObject('case-1', 20);

		$this->assertSame(['object_uuid=case-1'], $this->where);
		$this->assertSame(['9', 'whatsapp', 'parked', 'case-1', 'handler', 'refused'], [
			$rows[0]['id'], $rows[0]['channel'], $rows[0]['state'], $rows[0]['objectUuid'], $rows[0]['author'], $rows[0]['lastError'],
		]);
	}

	public function testFindAnswersTheRowOrNull(): void {
		$this->assertSame('3', $this->store(1, [['id' => 3, 'state' => 'pending']])->find('3')['id']);
		$this->assertSame(['id=3'], $this->where);
		$this->assertNull($this->store(1, [])->find('4'));
	}
}
