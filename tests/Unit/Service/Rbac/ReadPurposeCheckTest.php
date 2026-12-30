<?php

/**
 * ReadPurposeCheck: only a stored register and schema reach the purpose guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit tests; the signature IS the contract.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Rbac\ReadPurposeCheck;
use PHPUnit\Framework\TestCase;

final class ReadPurposeCheckTest extends TestCase {
	public function testStoredOnesReachTheGuard(): void {
		$register = new Register();
		$schema   = new Schema();
		$guard    = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->expects($this->once())->method('enforce')->with($register, $schema)->willReturn('AWB');
		$guard->method('allows')->with($register, null)->willReturn(true);

		$check = new ReadPurposeCheck($guard);

		$this->assertSame('AWB', $check->enforce($register, $schema));
		$this->assertTrue($check->allows($register, null));
	}

	public function testAForeignRegisterIsRefused(): void {
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->expects($this->never())->method('allows');
		$guard->expects($this->never())->method('enforce');
		$check = new ReadPurposeCheck($guard);

		$this->assertFalse($check->allows($this->createMock(RegisterInterface::class), new Schema()));

		$this->expectException(NotAuthorizedException::class);
		$check->enforce($this->createMock(RegisterInterface::class), null);
	}

	public function testAForeignSchemaIsRefused(): void {
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->expects($this->never())->method('allows');
		$check = new ReadPurposeCheck($guard);

		$this->assertFalse($check->allows(new Register(), $this->createMock(SchemaInterface::class)));
		$this->assertFalse($check->allows(null, $this->createMock(SchemaInterface::class)));
	}
}
