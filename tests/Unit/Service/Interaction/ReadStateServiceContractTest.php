<?php

/**
 * The read state service is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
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

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\AppInfo\ClassAliasMap;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadStateServiceInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Interaction\ReadStateService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
#[UsesClass(ClassAliasMap::class)]
class ReadStateServiceContractTest extends TestCase {

	/**
	 * The read state service implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheServiceKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Interaction\\ReadStateServiceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(ReadStateService::class, ReadStateServiceInterface::class));
		$this->assertTrue(is_subclass_of(ReadStateService::class, $former));
	}//end testTheServiceKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the service and keeps its seven methods.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheService(): void {
		$contract = new ReflectionClass(ReadStateServiceInterface::class);
		$methods  = array_map(static fn ($method): string => $method->getName(), $contract->getMethods());
		sort($methods);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['callerUid', 'cleanupForObject', 'invalidate', 'markRead', 'markUnread', 'readStateFor', 'unreadCounts'], $methods);
		$this->assertSame(
			ReadStateService::class,
			CoreServiceBindings::BINDINGS[ReadStateServiceInterface::class] ?? null
		);
	}//end testTheContractIsACoreContractBoundToTheService()
}//end class
