<?php

/**
 * The field encryption handler is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\FieldEncryptionHandlerInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Checks the contract's place, its methods, its binding and its former name.
 */
#[CoversNothing]
class FieldEncryptionHandlerContractTest extends TestCase {

	/**
	 * The handler implements the contract under its new and its former name.
	 *
	 * The former name resolves through the class-alias map that tests/bootstrap-unit.php loads;
	 * under a bootstrap without it (phpunit-unit-local.xml) this check fails.
	 *
	 * @return void
	 */
	public function testTheHandlerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\FieldEncryptionHandlerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(FieldEncryptionHandler::class, FieldEncryptionHandlerInterface::class));
		$this->assertTrue(is_subclass_of(FieldEncryptionHandler::class, $former));
	}//end testTheHandlerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, offers its five methods, and Core binds it to the handler.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheHandler(): void {
		$contract = new ReflectionClass(FieldEncryptionHandlerInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['encryptProperties', 'encryptValue', 'isEnvelope', 'needsRewrap', 'rewrap'], $methods);
		$this->assertSame(FieldEncryptionHandler::class, CoreServiceBindings::BINDINGS[FieldEncryptionHandlerInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheHandler()
}//end class
