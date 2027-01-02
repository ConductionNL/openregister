<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterBatchFinder;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DbException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A batch keeps the ids that resolve, in order, and leaves out the rest with
 * a log line: unresolved ids at debug level, database errors as a warning.
 */
final class RegisterBatchFinderTest extends TestCase {

	/**
	 * A register with this id.
	 *
	 * @param int $id The register id.
	 *
	 * @return Register
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	public function testTheRegistersThatResolveAreKeptInTheOrderOfTheIds(): void {
		$found = [3 => $this->register(3), 1 => $this->register(1)];
		$batch = new RegisterBatchFinder(
			logger: $this->createMock(LoggerInterface::class),
			find: static fn (int|string $id, bool $rbac, bool $multitenancy): Register => $found[$id]
		);

		$result = $batch->registers(ids: [3, 1], rbac: true, multitenancy: true);

		$this->assertSame([$found[3], $found[1]], $result);
	}

	public function testTheFlagsArePassedToFind(): void {
		$seen  = [];
		$batch = new RegisterBatchFinder(
			logger: $this->createMock(LoggerInterface::class),
			find: function (int|string $id, bool $rbac, bool $multitenancy) use (&$seen): Register {
				$seen[] = [$id, $rbac, $multitenancy];
				return $this->register((int) $id);
			}
		);

		$batch->registers(ids: [7], rbac: false, multitenancy: true);
		$batch->registers(ids: [8], rbac: true, multitenancy: false);

		$this->assertSame([[7, false, true], [8, true, false]], $seen);
	}

	public function testAnUnresolvedIdIsLeftOutAndLoggedAtDebugLevel(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('debug')->with(
			RegisterBatchFinder::SKIP_UNRESOLVED,
			$this->callback(static fn (array $context): bool => in_array($context['id'], [2, 4], true) && $context['exception'] === 'no')
		);
		$logger->expects($this->never())->method('warning');

		$kept  = $this->register(5);
		$batch = new RegisterBatchFinder(
			logger: $logger,
			find: static function (int|string $id) use ($kept): Register {
				return match ($id) {
					2 => throw new DoesNotExistException('no'),
					4 => throw new MultipleObjectsReturnedException('no'),
					default => $kept,
				};
			}
		);

		$this->assertSame([$kept], $batch->registers(ids: [2, 5, 4], rbac: true, multitenancy: true));
	}

	public function testADatabaseErrorDropsOnlyThatIdAndIsLoggedAsAWarning(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			RegisterBatchFinder::SKIP_DB_ERROR,
			['id' => 9, 'exception' => 'db down']
		);
		$logger->expects($this->never())->method('debug');

		$kept  = $this->register(6);
		$batch = new RegisterBatchFinder(
			logger: $logger,
			find: static function (int|string $id) use ($kept): Register {
				if ($id === 9) {
					throw new DbException('db down');
				}

				return $kept;
			}
		);

		$this->assertSame([$kept, $kept], $batch->registers(ids: [6, 9, 6], rbac: true, multitenancy: true));
	}

	public function testAnEmptyBatchFindsNothing(): void {
		$batch = new RegisterBatchFinder(
			logger: $this->createMock(LoggerInterface::class),
			find: static fn (): Register => throw new \LogicException('find must not be called')
		);

		$this->assertSame([], $batch->registers(ids: [], rbac: true, multitenancy: true));
	}
}
