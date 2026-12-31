<?php

/**
 * The bulk translation service is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\BulkTranslationServiceInterface;
use OCA\OpenRegister\Service\BulkTranslationService;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class BulkTranslationServiceContractTest extends TestCase {

	/**
	 * The bulk translation service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\BulkTranslationServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(BulkTranslationService::class, BulkTranslationServiceInterface::class));
		$this->assertTrue(is_subclass_of(BulkTranslationService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the service and keeps its one method.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(BulkTranslationServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		$request  = $contract->getMethod('translate')->getParameters()[0]->getType();

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['translate'], $methods);
		$this->assertSame(ObjectTranslationRequest::class, (string) $request);
		$this->assertSame(BulkTranslationService::class, ContractBindings::bindings()[BulkTranslationServiceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
