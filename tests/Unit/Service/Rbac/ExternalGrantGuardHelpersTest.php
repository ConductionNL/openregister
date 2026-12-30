<?php

/**
 * ExternalGrantGuard helpers: an entry that is no rule has no end, a plain principal, or none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ExternalGrantGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExternalGrantGuard::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ExternalGrantGuardHelpersTest extends TestCase {

	/**
	 * Invoke a private method on a fresh guard.
	 *
	 * @param string $method The method
	 * @param mixed  $entry  The entry
	 *
	 * @return mixed
	 */
	private function call(string $method, mixed $entry): mixed {
		$guard = (new \ReflectionClass(ExternalGrantGuard::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(ExternalGrantGuard::class, $method))->invoke($guard, $entry);
	}//end call()

	/**
	 * A string entry has no end.
	 *
	 * @return void
	 */
	public function testAStringEntryHasNoEnd(): void {
		$this->assertNull($this->call('endOf', 'group:admin'));
	}//end testAStringEntryHasNoEnd()

	/**
	 * A string entry is its own principal; a scalar that is neither names none.
	 *
	 * @return void
	 */
	public function testPrincipalOfStringsAndJunk(): void {
		$this->assertSame('group:admin', $this->call('principalOf', 'group:admin'));
		$this->assertSame('', $this->call('principalOf', 42));
	}//end testPrincipalOfStringsAndJunk()
}//end class
