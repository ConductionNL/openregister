<?php

/**
 * The lock and the save of an upsert on a declared key.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\Core\UniqueConstraintListenerInterface;
use OCA\OpenRegister\Service\Object\UpsertOnKeyException;
use OCA\OpenRegister\Service\Object\UpsertOnKeyGuard;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\TestCase;

/**
 * Taking the key's lock, and refusing a save a hidden record blocks.
 */
class UpsertOnKeyGuardTest extends TestCase {
	private const CONSTRAINT = ['name' => 'by-email', 'properties' => ['email'], 'action' => 'refuse'];

	public function testAcquireTakesTheExclusiveLockOnce(): void {
		$provider = $this->createMock(ILockingProvider::class);
		$provider->expects($this->once())->method('acquireLock')->with('openregister/upsert/x', ILockingProvider::LOCK_EXCLUSIVE);

		(new UpsertOnKeyGuard(lockingProvider: $provider))->acquire(lockPath: 'openregister/upsert/x');
	}

	public function testSaveReturnsTheSavedRecord(): void {
		$object = new ObjectEntity();
		$guard  = new UpsertOnKeyGuard(lockingProvider: $this->createMock(ILockingProvider::class));

		$this->assertSame($object, $guard->save(save: static fn (): ObjectEntity => $object, constraint: self::CONSTRAINT));
	}

	public function testSaveTurnsAHiddenHolderIntoA409NamingNoUuid(): void {
		$guard  = new UpsertOnKeyGuard(lockingProvider: $this->createMock(ILockingProvider::class));
		$stop   = new HookStoppedException('stopped', ['code' => UniqueConstraintListenerInterface::ERROR_CODE, 'constraint' => 'reported-name']);
		$thrown = null;
		try {
			$guard->save(save: static function () use ($stop): ObjectEntity {
				throw $stop;
			}, constraint: self::CONSTRAINT);
		} catch (UpsertOnKeyException $exception) {
			$thrown = $exception;
		}

		$this->assertInstanceOf(UpsertOnKeyException::class, $thrown);
		$this->assertSame(409, $thrown->getStatusCode());
		$this->assertSame('reported-name', $thrown->getBody()['constraint']);
		$this->assertSame($stop, $thrown->getPrevious());
	}

	public function testSaveRethrowsAnotherHookRefusal(): void {
		$guard = new UpsertOnKeyGuard(lockingProvider: $this->createMock(ILockingProvider::class));
		$this->expectException(HookStoppedException::class);

		$guard->save(save: static function (): ObjectEntity {
			throw new HookStoppedException('stopped', ['code' => 'other']);
		}, constraint: self::CONSTRAINT);
	}
}
