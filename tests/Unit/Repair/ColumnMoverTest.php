<?php

/**
 * Tests for the shared column mover of the Dutch-to-English repair steps.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.openregister.app
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\Support\ColumnMove;
use OCA\OpenRegister\Repair\Support\ColumnMover;
use OCP\DB\Exception;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Repair\Support\ColumnMover::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\ColumnMove::class)]
class ColumnMoverTest extends TestCase {
	/** @var array<int, string> Every statement executed. */
	private array $executed = [];

	/** @var array<int, string> Warnings logged. */
	private array $warnings = [];

	/**
	 * A mover over a database that records statements, or refuses them.
	 *
	 * @param bool $refuses Whether every statement throws.
	 *
	 * @return ColumnMover
	 */
	private function mover(bool $refuses = false): ColumnMover {
		$this->executed = [];
		$this->warnings = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql) use ($refuses): int {
				if ($refuses === true) {
					throw new Exception('statement rejected');
				}

				$this->executed[] = $sql;
				return 1;
			}
		);
		$db->method('getDatabasePlatform')->willReturn(
			new class {
				/**
				 * @param string $identifier Identifier to quote.
				 *
				 * @return string
				 */
				public function quoteSingleIdentifier(string $identifier): string {
					return '"' . $identifier . '"';
				}
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new ColumnMover($db, $logger, 'SomeStep');
	}//end mover()

	/**
	 * Renaming issues one RENAME COLUMN and answers 'renamed'.
	 *
	 * @return void
	 */
	public function testRenameRenamesTheColumn(): void {
		$result = $this->mover()->rename(new ColumnMove('t', 'titel', 'title'));

		$this->assertSame('renamed', $result);
		$this->assertSame(['ALTER TABLE "t" RENAME COLUMN "titel" TO "title"'], $this->executed);
	}//end testRenameRenamesTheColumn()

	/**
	 * Back-filling copies only into rows where the new column is empty and the old one is not.
	 *
	 * @return void
	 */
	public function testBackfillCopiesOnlyIntoEmptyCells(): void {
		$result = $this->mover()->backfill(new ColumnMove('t', 'titel', 'title'));

		$this->assertSame('copied', $result);
		$this->assertSame(['UPDATE "t" SET "title" = "titel" WHERE "title" IS NULL AND "titel" IS NOT NULL'], $this->executed);
	}//end testBackfillCopiesOnlyIntoEmptyCells()

	/**
	 * A rejected statement is logged under the step's label and answered null.
	 *
	 * @return void
	 */
	public function testARejectedStatementIsLoggedUnderTheLabel(): void {
		$mover = $this->mover(refuses: true);

		$this->assertNull($mover->rename(new ColumnMove('t', 'titel', 'title')));
		$this->assertNull($mover->backfill(new ColumnMove('t', 'titel', 'title')));
		$this->assertCount(2, $this->warnings);
		$this->assertStringStartsWith('SomeStep: ', $this->warnings[0]);
	}//end testARejectedStatementIsLoggedUnderTheLabel()
}//end class
