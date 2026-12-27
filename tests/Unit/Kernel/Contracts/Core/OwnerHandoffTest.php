<?php

/**
 * Tests for the OwnerHandoff value and its named constructors.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\CallerNotice;
use Error;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A handoff is built only through toOwner() and quietlyTo(), and cannot be changed afterwards.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class OwnerHandoffTest extends TestCase {

	/**
	 * toOwner() names the new owner and tells the previous owner, also when that is the caller.
	 *
	 * @return void
	 */
	public function testToOwnerIsNotQuiet(): void {
		$handoff = OwnerHandoff::toOwner(newOwner: 'alice');

		self::assertSame(expected: 'alice', actual: $handoff->newOwner);
		self::assertSame(expected: CallerNotice::Send, actual: $handoff->callerNotice);
	}//end testToOwnerIsNotQuiet()

	/**
	 * quietlyTo() names the new owner and keeps a caller who was the owner from hearing of it.
	 *
	 * @return void
	 */
	public function testQuietlyToIsQuiet(): void {
		$handoff = OwnerHandoff::quietlyTo(newOwner: 'bob');

		self::assertSame(expected: 'bob', actual: $handoff->newOwner);
		self::assertSame(expected: CallerNotice::Skip, actual: $handoff->callerNotice);
	}//end testQuietlyToIsQuiet()

	/**
	 * Both fields are readonly, so a handoff cannot change once made.
	 *
	 * @return void
	 */
	public function testHandoffIsImmutable(): void {
		$class = new ReflectionClass(objectOrClass: OwnerHandoff::class);

		self::assertTrue(condition: $class->getProperty(name: 'newOwner')->isReadOnly());
		self::assertTrue(condition: $class->getProperty(name: 'callerNotice')->isReadOnly());

		$handoff = OwnerHandoff::quietlyTo(newOwner: 'carol');
		$this->expectException(exception: Error::class);
		$handoff->callerNotice = CallerNotice::Send;
	}//end testHandoffIsImmutable()
}//end class
