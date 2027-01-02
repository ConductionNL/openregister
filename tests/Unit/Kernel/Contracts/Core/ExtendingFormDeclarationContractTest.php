<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The extends-form declaration vocabulary is a Core contract: the property
 * vocabulary controller and the form values name it in lib/Kernel/Contracts/Core,
 * ExtendingFormDeclaration implements it, the Core bindings bind it, the
 * extends-form validator contract still extends it, and the former name still
 * resolves to the same interface.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Core\ExtendingFormDeclarationInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use OCA\OpenRegister\Service\Schemas\ExtendingFormValidatorInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
final class ExtendingFormDeclarationContractTest extends TestCase {
	public function testTheContractLivesInTheCoreContractsNamespace(): void {
		$contract = new ReflectionClass(ExtendingFormDeclarationInterface::class);

		$this->assertTrue($contract->isInterface());
		$this->assertSame('OCA\OpenRegister\Kernel\Contracts\Core', $contract->getNamespaceName());
		$this->assertSame(['fromSchema', 'describe'], get_class_methods(ExtendingFormDeclarationInterface::class));
		$this->assertSame('x-openregister-extends-form', ExtendingFormDeclarationInterface::ANNOTATION);
	}

	public function testTheDeclarationImplementsItAndTheCoreBindingsBindIt(): void {
		$this->assertTrue(is_a(ExtendingFormDeclaration::class, ExtendingFormDeclarationInterface::class, true));
		$this->assertTrue(is_a(ExtendingFormValidatorInterface::class, ExtendingFormDeclarationInterface::class, true));
		$this->assertSame(
			ExtendingFormDeclaration::class,
			CoreServiceBindings::BINDINGS[ExtendingFormDeclarationInterface::class]
		);
	}

	public function testTheFormerNameResolvesToTheContract(): void {
		$formerName = 'OCA\OpenRegister\Service\Schemas\ExtendingFormDeclarationInterface';

		$this->assertTrue(interface_exists($formerName));
		$this->assertSame(
			ExtendingFormDeclarationInterface::class,
			(new ReflectionClass($formerName))->getName()
		);
	}
}
