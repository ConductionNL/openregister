<?php

/**
 * The translation projection service is a contract the Core area offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionServiceInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\TranslationProjectionService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
class TranslationProjectionServiceContractTest extends TestCase {

	/**
	 * The service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\TranslationProjectionServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(TranslationProjectionService::class, TranslationProjectionServiceInterface::class));
		$this->assertTrue(is_subclass_of(TranslationProjectionService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, keeps its two methods and is bound to the service.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(TranslationProjectionServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['project', 'purge'], $methods);
		$this->assertSame(TranslationProjectionService::class, CoreServiceBindings::BINDINGS[TranslationProjectionServiceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
