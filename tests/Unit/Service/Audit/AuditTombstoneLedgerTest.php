<?php

/**
 * Tests for the tombstone ledger (#2328): appends chain, verification catches edits,
 * adoption runs once, and an unkeyed entry after a keyed one is a break.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- mock callbacks use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditTombstoneLedger;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCA\OpenRegister\Service\AuditChainKey;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

class AuditTombstoneLedgerTest extends TestCase {

	/**
	 * Tables by name, each a list of rows keyed by id.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $tables = ['openregister_audit_tombstones' => [], 'openregister_audit_trails' => []];

	/**
	 * App config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	private function ledger(?AuditChainKey $key = null): AuditTombstoneLedger {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $k, string $d = ''): string => ($this->config[$k] ?? $d));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $k, string $v): bool {
			$this->config[$k] = $v;
			return true;
		});

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->builder());

		return new AuditTombstoneLedger($db, $this->createMock(ILockingProvider::class), $appConfig, $key);
	}//end ledger()

	private function keyedChain(): AuditChainKey {
		$key = $this->createMock(AuditChainKey::class);
		$key->method('keyedFrom')->willReturn(1);
		$key->method('hmac')->willReturnCallback(static fn (string $data): string => hash_hmac('sha256', $data, 'test-key'));
		return $key;
	}//end keyedChain()

	/**
	 * A query builder over $this->tables, understanding only what the ledger builds.
	 */
	private function builder(): IQueryBuilder {
		$state = (object)['columns' => [], 'kind' => null, 'table' => null, 'conditions' => [], 'order' => 'ASC', 'limit' => null, 'values' => []];
		$tokens = [];

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('gt')->willReturnCallback(function (string $col, mixed $value) use (&$tokens): string {
			$tokens[] = static fn (array $row): bool => (int)$row[$col] > (int)$value;
			return (string)(count($tokens) - 1);
		});
		$expr->method('in')->willReturnCallback(function (string $col, mixed $value) use (&$tokens): string {
			$tokens[] = static fn (array $row): bool => in_array((int)$row[$col], array_map('intval', (array)$value), true);
			return (string)(count($tokens) - 1);
		});
		$expr->method('isNotNull')->willReturnCallback(function (string $col) use (&$tokens): string {
			$tokens[] = static fn (array $row): bool => ($row[$col] ?? null) !== null;
			return (string)(count($tokens) - 1);
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): mixed => $value);
		$qb->method('select')->willReturnCallback(function (mixed ...$columns) use ($qb, $state): IQueryBuilder {
			$state->kind = 'select';
			$state->columns = $columns;
			return $qb;
		});
		$qb->method('from')->willReturnCallback(function (string $table) use ($qb, $state): IQueryBuilder {
			$state->table = $table;
			return $qb;
		});
		foreach (['where', 'andWhere'] as $method) {
			$qb->method($method)->willReturnCallback(function (string $token) use ($qb, $state, &$tokens): IQueryBuilder {
				$state->conditions[] = $tokens[(int)$token];
				return $qb;
			});
		}

		$qb->method('orderBy')->willReturnCallback(function (string $col, string $order) use ($qb, $state): IQueryBuilder {
			$state->order = $order;
			return $qb;
		});
		$qb->method('setMaxResults')->willReturnCallback(function (?int $limit) use ($qb, $state): IQueryBuilder {
			$state->limit = $limit;
			return $qb;
		});
		$qb->method('insert')->willReturnCallback(function (string $table) use ($qb, $state): IQueryBuilder {
			$state->kind = 'insert';
			$state->table = $table;
			return $qb;
		});
		$qb->method('values')->willReturnCallback(function (array $values) use ($qb, $state): IQueryBuilder {
			$state->values = $values;
			return $qb;
		});
		$qb->method('executeStatement')->willReturnCallback(function () use ($state): int {
			$id = (count($this->tables[$state->table]) + 1);
			$this->tables[$state->table][$id] = ['id' => $id] + $state->values;
			return 1;
		});
		$qb->method('executeQuery')->willReturnCallback(fn (): IResult => $this->resultOf(rows: $this->selected(state: $state), column: ($state->columns[0] ?? 'id')));

		return $qb;
	}//end builder()

	private function selected(object $state): array {
		$rows = array_values(
			array_filter(
				$this->tables[$state->table],
				static function (array $row) use ($state): bool {
					foreach ($state->conditions as $condition) {
						if ($condition($row) === false) {
							return false;
						}
					}

					return true;
				}
			)
		);
		if ($state->order === 'DESC') {
			$rows = array_reverse($rows);
		}

		return ($state->limit === null) ? $rows : array_slice($rows, 0, $state->limit);
	}//end selected()

	private function resultOf(array $rows, string $column): IResult {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($rows);
		$result->method('fetchOne')->willReturn($rows[0][$column] ?? false);
		return $result;
	}//end resultOf()

	public function testRecordedEntriesChainAndVerify(): void {
		$ledger = $this->ledger();

		$this->assertSame(2, $ledger->record([7 => 'h7', 3 => 'h3'], AuditTombstoneLedgerInterface::REASON_RETENTION));
		$this->assertSame(1, $ledger->record([9 => 'h9'], AuditTombstoneLedgerInterface::REASON_DESTRUCTION));
		$this->assertSame(0, $ledger->record([9 => 'h9'], AuditTombstoneLedgerInterface::REASON_DESTRUCTION), 'A row is recorded once.');

		$rows = array_values($this->tables['openregister_audit_tombstones']);
		$this->assertSame([3, 7, 9], array_column($rows, 'audit_id'), 'Entries are appended in audit id order.');
		$this->assertSame($rows[0]['hash'], $rows[1]['previous_hash']);
		$this->assertSame($rows[1]['hash'], $rows[2]['previous_hash']);

		$report = $ledger->verify();
		$this->assertTrue($report['valid']);
		$this->assertSame(3, $report['entriesVerified']);
		$this->assertSame(3, $report['unkeyedEntries']);

		$this->assertSame(
			[3 => ['auditHash' => 'h3', 'reason' => 'retention'], 9 => ['auditHash' => 'h9', 'reason' => 'destruction']],
			$ledger->entriesFor([3, 9, 11])
		);
	}//end testRecordedEntriesChainAndVerify()

	public function testVerifyWalksOnIntoTheNextWindow(): void {
		$ledger = $this->ledger();
		$hashes = [];
		for ($id = 1; $id <= 501; $id++) {
			$hashes[$id] = 'h'.$id;
		}

		$ledger->record($hashes, AuditTombstoneLedgerInterface::REASON_RETENTION);

		// 501 entries take two windows of 500: the second must start after the last id of the first.
		$report = $ledger->verify();
		$this->assertTrue($report['valid']);
		$this->assertSame(501, $report['entriesVerified']);
		$this->assertNull($report['brokenAt']);
	}//end testVerifyWalksOnIntoTheNextWindow()

	public function testAnEditedEntryBreaksTheLedger(): void {
		$ledger = $this->ledger();
		$ledger->record([1 => 'h1', 2 => 'h2', 3 => 'h3'], AuditTombstoneLedgerInterface::REASON_RETENTION);

		// Re-point entry 2 at another audit row without re-linking it.
		$this->tables['openregister_audit_tombstones'][2]['audit_id'] = 5;

		$report = $ledger->verify();
		$this->assertFalse($report['valid']);
		$this->assertSame(2, $report['brokenAt']);
	}//end testAnEditedEntryBreaksTheLedger()

	public function testAnUnkeyedEntryAfterAKeyedOneIsABreak(): void {
		$keyed = $this->ledger(key: $this->keyedChain());
		$keyed->record([1 => 'h1'], AuditTombstoneLedgerInterface::REASON_RETENTION);

		// Someone without the key appends with the unkeyed link.
		$this->ledger()->record([2 => 'h2'], AuditTombstoneLedgerInterface::REASON_RETENTION);

		$report = $keyed->verify();
		$this->assertFalse($report['valid']);
		$this->assertSame(2, $report['brokenAt']);
	}//end testAnUnkeyedEntryAfterAKeyedOneIsABreak()

	public function testKeyedEntriesVerifyOnlyWithTheKey(): void {
		$keyed = $this->ledger(key: $this->keyedChain());
		$keyed->record([1 => 'h1', 2 => 'h2'], AuditTombstoneLedgerInterface::REASON_RETENTION);

		$this->assertTrue($keyed->verify()['valid']);
		$this->assertSame(0, $keyed->verify()['unkeyedEntries']);
		$this->assertFalse($this->ledger()->verify()['valid'], 'A keyed entry cannot be checked, so it cannot pass, without the key.');
	}//end testKeyedEntriesVerifyOnlyWithTheKey()

	public function testAdoptionTakesExistingTombstonesInOnce(): void {
		$this->tables['openregister_audit_trails'] = [
			1 => ['id' => 1, 'hash' => 'a1', 'purged_at' => null],
			2 => ['id' => 2, 'hash' => 'a2', 'purged_at' => '2026-01-01 00:00:00'],
			3 => ['id' => 3, 'hash' => null, 'purged_at' => '2026-01-01 00:00:00'],
			4 => ['id' => 4, 'hash' => 'a4', 'purged_at' => '2026-01-01 00:00:00'],
		];
		$ledger = $this->ledger();

		$this->assertFalse($ledger->isAdopted());
		$this->assertSame(2, $ledger->adopt());
		$this->assertTrue($ledger->isAdopted());
		$this->assertSame(
			[2 => ['auditHash' => 'a2', 'reason' => 'pre-ledger'], 4 => ['auditHash' => 'a4', 'reason' => 'pre-ledger']],
			$ledger->entriesFor([1, 2, 3, 4])
		);

		// A tombstone forged after adoption is never adopted.
		$this->tables['openregister_audit_trails'][1]['purged_at'] = '2026-12-08 00:00:00';
		$this->assertSame(0, $ledger->adopt());
		$this->assertArrayNotHasKey(1, $ledger->entriesFor([1]));
	}//end testAdoptionTakesExistingTombstonesInOnce()
}//end class
