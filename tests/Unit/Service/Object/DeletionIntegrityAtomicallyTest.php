<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DeletionIntegrity::atomically(): work that answers false is rolled back and
 * never committed; work that answers true is committed.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeletionIntegrity::class)]
final class DeletionIntegrityAtomicallyTest extends TestCase {

	/**
	 * Run work through atomically() and record the transaction steps.
	 *
	 * @param bool $answer What the work answers.
	 *
	 * @return array{0: bool, 1: array<int, string>}
	 */
	private function through(bool $answer): array {
		$steps = [];
		$db = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction', 'commit', 'rollBack'] as $step) {
			$db->method($step)->willReturnCallback(
				static function () use ($step, &$steps): void {
					$steps[] = $step;
				}
			);
		}

		$result = (new DeletionIntegrity($this->createMock(ReferentialIntegrityService::class), $db))->atomically(static fn (): bool => $answer);

		return [$result, $steps];
	}//end through()

	public function testWorkAnsweringFalseIsRolledBack(): void {
		$this->assertSame([false, ['beginTransaction', 'rollBack']], $this->through(answer: false));
	}//end testWorkAnsweringFalseIsRolledBack()

	public function testWorkAnsweringTrueIsCommitted(): void {
		$this->assertSame([true, ['beginTransaction', 'commit']], $this->through(answer: true));
	}//end testWorkAnsweringTrueIsCommitted()

	/**
	 * A cascade that throws midway rolls the whole transaction back, never commits, and the error reaches the caller.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function testWorkThatThrowsIsRolledBackNeverCommittedAndRethrown(): void {
		$steps = [];
		$db    = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction', 'commit', 'rollBack'] as $step) {
			$db->method($step)->willReturnCallback(
				static function () use ($step, &$steps): void {
					$steps[] = $step;
				}
			);
		}

		$integrity = new DeletionIntegrity($this->createMock(ReferentialIntegrityService::class), $db);

		try {
			$integrity->atomically(static function (): bool {
				throw new \RuntimeException('the 4th order cascade-delete failed');
			});
			$this->fail('The work exception must reach the caller.');
		} catch (\RuntimeException $e) {
			$this->assertSame('the 4th order cascade-delete failed', $e->getMessage());
		}

		$this->assertSame(['beginTransaction', 'rollBack'], $steps);
	}//end testWorkThatThrowsIsRolledBackNeverCommittedAndRethrown()
}//end class
