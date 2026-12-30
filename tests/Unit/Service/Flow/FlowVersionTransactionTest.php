<?php

/**
 * Unit tests for FlowVersionTransaction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Service\Flow\FlowVersionTransaction;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A version change commits when it returns, and rolls back, logs and rethrows when it throws.
 */
class FlowVersionTransactionTest extends TestCase {

	/**
	 * The calls made on the connection, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * A connection that records begin, commit and rollBack.
	 *
	 * @param bool $commitFails Whether commit() throws.
	 *
	 * @return IDBConnection
	 */
	private function connection(bool $commitFails=false): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('beginTransaction')->willReturnCallback(function (): void {
			$this->calls[] = 'begin';
		});
		$db->method('commit')->willReturnCallback(function () use ($commitFails): void {
			$this->calls[] = 'commit';
			if ($commitFails === true) {
				throw new RuntimeException('serialization failure');
			}
		});
		$db->method('rollBack')->willReturnCallback(function (): void {
			$this->calls[] = 'rollBack';
		});

		return $db;
	}//end connection()

	/**
	 * A change that returns commits and hands back the stored row, logging nothing.
	 *
	 * @return void
	 */
	public function testCommitsAndReturnsTheStoredRow(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$stored = new FlowVersion();

		$result = (new FlowVersionTransaction(db: $this->connection(), logger: $logger))->run(
			work: function () use ($stored): FlowVersion {
				$this->calls[] = 'work';
				return $stored;
			},
			flowId: 'flow-1',
			failure: 'Could not deprecate flow "flow-1"'
		);

		$this->assertSame(expected: $stored, actual: $result);
		$this->assertSame(expected: ['begin', 'work', 'commit'], actual: $this->calls);
	}//end testCommitsAndReturnsTheStoredRow()

	/**
	 * A change that throws is rolled back, logged with the flow, and rethrown.
	 *
	 * @return void
	 */
	public function testRollsBackLogsAndRethrowsAFailedChange(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[FlowVersionService] Publish failed for flow "flow-1": flow row locked',
			$this->callback(callback: static fn (array $context): bool => $context['flow'] === 'flow-1')
		);

		try {
			(new FlowVersionTransaction(db: $this->connection(), logger: $logger))->run(
				work: static function (): FlowVersion {
					throw new RuntimeException('flow row locked');
				},
				flowId: 'flow-1',
				failure: 'Publish failed for flow "flow-1"'
			);
			$this->fail(message: 'The failure was swallowed.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'flow row locked', actual: $e->getMessage());
		}

		$this->assertSame(expected: ['begin', 'rollBack'], actual: $this->calls);
	}//end testRollsBackLogsAndRethrowsAFailedChange()

	/**
	 * A commit that fails is rolled back and rethrown like a failed change.
	 *
	 * @return void
	 */
	public function testRollsBackAFailedCommit(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[FlowVersionService] Could not create a draft of flow "flow-2": serialization failure'
		);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'serialization failure');

		try {
			(new FlowVersionTransaction(db: $this->connection(commitFails: true), logger: $logger))->run(
				work: static fn (): FlowVersion => new FlowVersion(),
				flowId: 'flow-2',
				failure: 'Could not create a draft of flow "flow-2"'
			);
		} finally {
			$this->assertSame(expected: ['begin', 'commit', 'rollBack'], actual: $this->calls);
		}
	}//end testRollsBackAFailedCommit()
}//end class
