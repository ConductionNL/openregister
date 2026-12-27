<?php

/**
 * The object read of an extend-references step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ExtendObjectRead;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ExtendObjectRead
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 */
final class ExtendObjectReadTest extends TestCase {

	/**
	 * The reader over objects that run as the given user and a lookup that runs its operation.
	 *
	 * @param IUser  $owner  The expected acting user.
	 * @param object $found  What find() returns.
	 *
	 * @return ExtendObjectRead
	 */
	private function reader(IUser $owner, ?\OCA\OpenRegister\Db\ObjectEntity $found): ExtendObjectRead {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation) use ($owner): mixed {
				$this->assertSame($owner, $user);

				return $operation();
			}
		);
		$objects->method('find')->with(id: 'abc')->willReturn($found);
		$lookups = $this->createMock(LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new ExtendObjectRead(objects: $objects, lookups: $lookups);
	}//end reader()

	/**
	 * The object is read as the acting user.
	 *
	 * @return void
	 */
	public function testTheObjectIsReadAsTheActingUser(): void {
		$owner  = $this->createMock(IUser::class);
		$object = new \OCA\OpenRegister\Db\ObjectEntity();

		$this->assertSame($object, $this->reader($owner, $object)->readAs(owner: $owner, identifier: 'abc'));
	}//end testTheObjectIsReadAsTheActingUser()

	/**
	 * An object that is not found is refused.
	 *
	 * @return void
	 */
	public function testAMissingObjectIsRefused(): void {
		$owner = $this->createMock(IUser::class);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Object not found');

		$this->reader($owner, null)->readAs(owner: $owner, identifier: 'abc');
	}//end testAMissingObjectIsRefused()
}//end class
