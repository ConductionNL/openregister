<?php

/**
 * A read on a magic table missing a schema column repairs the table once and reads again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-a-read-repairs-a-missing-column/specs/magic-table-reads/spec.md#requirement-a-read-on-a-table-missing-a-schema-column-repairs-the-table-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDriftRetry;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The table of dossiq's caseType lost track of a renamed property and every
 * search answered 500 "Unknown column 't.catalogus'" until something wrote to it.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(MagicColumnDriftRetry::class)]
class MagicColumnDriftRetryTest extends TestCase {

	/**
	 * A database failure with a given reason, as Nextcloud's connection raises it.
	 *
	 * @param int|null $reason The reason.
	 *
	 * @return DbException
	 */
	private function dbFailure(?int $reason): DbException {
		return new class ('SQLSTATE[42S22]: Unknown column', $reason) extends DbException {
			public function __construct(string $message, private readonly ?int $reasonCode) {
				parent::__construct($message);
			}

			public function getReason(): ?int {
				return $this->reasonCode;
			}
		};
	}//end dbFailure()

	public function testAReadThatSucceedsNeverRepairs(): void {
		$repairs = 0;
		$result  = (new MagicColumnDriftRetry())->run(
			read: fn () => ['row'],
			repair: function () use (&$repairs): void {
				$repairs++;
			}
		);

		$this->assertSame(['row'], $result);
		$this->assertSame(0, $repairs);
	}//end testAReadThatSucceedsNeverRepairs()

	public function testAMissingColumnIsRepairedOnceAndReadAgain(): void {
		$reads   = 0;
		$repairs = 0;
		$failure = $this->dbFailure(DbException::REASON_INVALID_FIELD_NAME);
		$result  = (new MagicColumnDriftRetry())->run(
			read: function () use (&$reads, $failure): int {
				$reads++;
				if ($reads === 1) {
					throw $failure;
				}

				return 7;
			},
			repair: function () use (&$repairs): void {
				$repairs++;
			}
		);

		$this->assertSame(7, $result);
		$this->assertSame(2, $reads);
		$this->assertSame(1, $repairs);
	}//end testAMissingColumnIsRepairedOnceAndReadAgain()

	public function testAnyOtherFailureIsThrownWithoutARepair(): void {
		$repairs = 0;
		$failure = $this->dbFailure(DbException::REASON_SYNTAX_ERROR);

		try {
			(new MagicColumnDriftRetry())->run(
				read: function () use ($failure): never {
					throw $failure;
				},
				repair: function () use (&$repairs): void {
					$repairs++;
				}
			);
			$this->fail('The failure should be thrown.');
		} catch (DbException $thrown) {
			$this->assertSame($failure, $thrown);
		}

		$this->assertSame(0, $repairs);
	}//end testAnyOtherFailureIsThrownWithoutARepair()

	public function testASecondFailureIsThrownAndNotRetriedAgain(): void {
		$reads   = 0;
		$repairs = 0;
		$second  = $this->dbFailure(DbException::REASON_INVALID_FIELD_NAME);

		try {
			(new MagicColumnDriftRetry())->run(
				read: function () use (&$reads, $second): never {
					$reads++;
					if ($reads === 1) {
						throw $this->dbFailure(DbException::REASON_INVALID_FIELD_NAME);
					}

					throw $second;
				},
				repair: function () use (&$repairs): void {
					$repairs++;
				}
			);
			$this->fail('The second failure should be thrown.');
		} catch (DbException $thrown) {
			$this->assertSame($second, $thrown);
		}

		$this->assertSame(2, $reads);
		$this->assertSame(1, $repairs);
	}//end testASecondFailureIsThrownAndNotRetriedAgain()

	public function testARepairThatFailsThrowsTheReadsFailure(): void {
		$reads   = 0;
		$failure = $this->dbFailure(DbException::REASON_INVALID_FIELD_NAME);

		try {
			(new MagicColumnDriftRetry())->run(
				read: function () use (&$reads, $failure): never {
					$reads++;
					throw $failure;
				},
				repair: function (): never {
					throw new RuntimeException('ALTER refused');
				}
			);
			$this->fail('The read failure should be thrown.');
		} catch (DbException $thrown) {
			$this->assertSame($failure, $thrown);
		}

		$this->assertSame(1, $reads);
	}//end testARepairThatFailsThrowsTheReadsFailure()

	public function testAMissingColumnIsRecognisedThroughTheWrappingChain(): void {
		$wrapped = new RuntimeException(
			'search failed',
			0,
			new RuntimeException('query failed', 0, $this->dbFailure(DbException::REASON_INVALID_FIELD_NAME))
		);

		$this->assertTrue(MagicColumnDriftRetry::isMissingColumn(error: $wrapped));
		$this->assertFalse(MagicColumnDriftRetry::isMissingColumn(error: new RuntimeException('other')));
		$this->assertFalse(MagicColumnDriftRetry::isMissingColumn(error: $this->dbFailure(null)));
	}//end testAMissingColumnIsRecognisedThroughTheWrappingChain()

	public function testDoctrinesInvalidFieldNameIsAMissingColumn(): void {
		$driver  = $this->createMock(\Doctrine\DBAL\Driver\Exception::class);
		$doctrine = new \Doctrine\DBAL\Exception\InvalidFieldNameException($driver, null);

		$this->assertTrue(MagicColumnDriftRetry::isMissingColumn(error: new RuntimeException('wrapped', 0, $doctrine)));
	}//end testDoctrinesInvalidFieldNameIsAMissingColumn()
}//end class
