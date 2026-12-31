<?php

/**
 * ObjectIndexMapper's edges: unreadable config, the backfill cursor, ignored tables, a failed copy, a miss.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\ObjectIndexProbe;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The statements of ObjectIndexMapper no other unit test ran (pcov, 13 of 207).
 */
#[CoversClass(\OCA\OpenRegister\Db\ObjectIndexMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectIndexProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectIndexMapperServices::class)]
final class ObjectIndexMapperEdgesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A mapper over the given connection and config, with a silent logger.
	 *
	 * @param IDBConnection        $db     The connection.
	 * @param IAppConfig|null      $config The config, or a stub.
	 * @param LoggerInterface|null $logger The logger, or a stub.
	 *
	 * @return ObjectIndexMapper The mapper.
	 */
	private function mapper(IDBConnection $db, ?IAppConfig $config = null, ?LoggerInterface $logger = null): ObjectIndexMapper {
		return new ObjectIndexMapper($db, new \OCA\OpenRegister\Db\ObjectIndexMapperServices($config ?? $this->createStub(IAppConfig::class), $logger ?? $this->createStub(LoggerInterface::class)));
	}//end mapper()

	/**
	 * The index reads only when it is complete and not switched off; a config that fails means no.
	 *
	 * @return void
	 */
	public function testTheIndexIsReadableOnlyWhenCompleteAndOn(): void {
		foreach ([['1', '1', true], ['1', '0', false], ['0', '1', false]] as [$complete, $reads, $expected]) {
			$config = $this->createStub(IAppConfig::class);
			$config->method('getValueString')->willReturnMap(
				[
					['openregister', ObjectIndexMapper::COMPLETE_KEY, '0', false, $complete],
					['openregister', ObjectIndexMapper::READS_KEY, '1', false, $reads],
				]
			);
			$this->assertSame($expected, $this->mapper($this->createStub(IDBConnection::class), $config)->isReadable(), $complete . '/' . $reads);
		}

		$failing = $this->createStub(IAppConfig::class);
		$failing->method('getValueString')->willThrowException(new RuntimeException('config table locked'));
		$this->assertFalse($this->mapper($this->createStub(IDBConnection::class), $failing)->isReadable());
	}//end testTheIndexIsReadableOnlyWhenCompleteAndOn()

	/**
	 * The backfill cursor is read and moved under its own key.
	 *
	 * @return void
	 */
	public function testTheBackfillCursorIsReadAndMoved(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('openregister', ObjectIndexMapper::CURSOR_KEY, '')->willReturn('openregister_table_3_7');
		$config->expects($this->once())->method('setValueString')
			->with('openregister', ObjectIndexMapper::CURSOR_KEY, 'openregister_table_4_9')->willReturn(true);

		$mapper = $this->mapper($this->createStub(IDBConnection::class), $config);
		$this->assertSame('openregister_table_3_7', $mapper->cursor());
		$mapper->setCursor('openregister_table_4_9');
	}//end testTheBackfillCursorIsReadAndMoved()

	/**
	 * Forgetting or marking rows of a table that is not a magic table, or no rows, writes nothing.
	 *
	 * @return void
	 */
	public function testOtherTablesAndNoRowsWriteNothing(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');
		$db->expects($this->never())->method('beginTransaction');
		$db->expects($this->never())->method('executeStatement');
		// No rows to touch opens no savepoint either.
		$db->expects($this->never())->method('inTransaction');
		$mapper = $this->mapper($db);

		$mapper->forget('oc_users', ['u-1']);
		$mapper->forget('openregister_table_4_9', []);
		$mapper->markDeleted('openregister_registers', ['u-1']);
		$mapper->markDeleted('openregister_table_4_9', [], false);
		$this->assertSame(0, $mapper->syncTable('openregister_table_4_9; DROP TABLE oc_users'));
	}//end testOtherTablesAndNoRowsWriteNothing()

	/**
	 * A copy that fails is rolled back and thrown on, never committed.
	 *
	 * @return void
	 */
	public function testAFailedCopyIsRolledBackAndThrownOn(): void {
		$this->queryLog = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		$db->expects($this->once())->method('beginTransaction');
		$failure = new RuntimeException('relation "oc_openregister_table_4_9" does not exist');
		$db->expects($this->once())->method('executeStatement')->willThrowException($failure);
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		try {
			$this->mapper($db)->syncTable('openregister_table_4_9');
			$this->fail('a failed copy returned');
		} catch (RuntimeException $e) {
			$this->assertSame($failure, $e);
		}

		$this->assertContains('#1 delete(' . ObjectIndexMapper::TABLE . ', NULL)', $this->queryLog, 'the old rows were cleared inside the transaction first');
	}//end testAFailedCopyIsRolledBackAndThrownOn()

	/**
	 * An identifier found nowhere probes the uuid and slug, then the uri, and answers with no tables.
	 *
	 * @return void
	 */
	public function testAnIdentifierFoundNowhereProbesEveryColumnSetAndFindsNothing(): void {
		$this->queryLog = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$this->assertSame([], $this->mapper($db)->locate(new ObjectIndexProbe('onbekende-zaak', false, null)));
		$this->assertCount(2, array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
		$this->assertNotEmpty(array_filter($this->queryLog, static fn (string $line): bool => str_starts_with($line, '#2 ') && str_contains($line, 'uri')), 'the second probe reads the uri');
	}//end testAnIdentifierFoundNowhereProbesEveryColumnSetAndFindsNothing()

	/**
	 * A failed write inside an object write's transaction whose savepoint also fails to roll back is logged twice.
	 *
	 * @return void
	 */
	public function testAFailedSavepointRollbackIsLoggedAndTheIndexMarkedIncomplete(): void {
		$db = $this->createStub(IDBConnection::class);
		$db->method('inTransaction')->willReturn(true);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('deadlock detected'));
		$db->method('rollBack')->willThrowException(new RuntimeException('no savepoint'));

		$errors = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string $message) use (&$errors): void {
				$errors[] = $message;
			}
		);
		$logger->expects($this->once())->method('warning')->with($this->anything(), ['reason' => 'setSlug failed']);

		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')->with('openregister', ObjectIndexMapper::COMPLETE_KEY, '0')->willReturn(true);

		$this->mapper($db, $config, $logger)->setSlug('openregister_table_4_9', 'u-1', 'mijn-zaak');

		$this->assertSame(['[ObjectIndex] savepoint rollback failed: no savepoint', '[ObjectIndex] setSlug failed: deadlock detected'], $errors);
	}//end testAFailedSavepointRollbackIsLoggedAndTheIndexMarkedIncomplete()
}//end class
