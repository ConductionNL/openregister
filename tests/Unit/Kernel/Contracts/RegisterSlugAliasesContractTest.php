<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The declared register slug map is a Kernel contract: the slug resolver reads
 * its constant from lib/Kernel/Contracts, RegisterSlugAliases implements it,
 * and the former name still resolves to the same interface.
 *
 * @spec openspec/specs/register-slug-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\RegisterSlugAliasesInterface;
use OCA\OpenRegister\Support\RegisterSlugAliases;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
final class RegisterSlugAliasesContractTest extends TestCase {
	public function testTheContractLivesInTheKernelContractsNamespace(): void {
		$contract = new ReflectionClass(RegisterSlugAliasesInterface::class);

		$this->assertTrue($contract->isInterface());
		$this->assertSame('OCA\OpenRegister\Kernel\Contracts', $contract->getNamespaceName());
		$this->assertSame([], get_class_methods(RegisterSlugAliasesInterface::class));
		$this->assertNotEmpty(RegisterSlugAliasesInterface::ALIASES);
	}

	public function testTheAliasesClassImplementsIt(): void {
		$this->assertTrue(is_a(RegisterSlugAliases::class, RegisterSlugAliasesInterface::class, true));
		$this->assertSame(RegisterSlugAliasesInterface::ALIASES, RegisterSlugAliases::ALIASES);
	}

	public function testTheFormerNameResolvesToTheContract(): void {
		$formerName = 'OCA\OpenRegister\Support\RegisterSlugAliasesInterface';

		$this->assertTrue(interface_exists($formerName));
		$this->assertSame(RegisterSlugAliasesInterface::class, (new ReflectionClass($formerName))->getName());
	}
}
