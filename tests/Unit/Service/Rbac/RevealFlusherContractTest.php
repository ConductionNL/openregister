<?php

/**
 * The reveal flusher is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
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

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\RevealFlusherInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversNothing]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RevealFlusherContractTest extends TestCase {

	/**
	 * The flusher implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheFlusherKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Rbac\\RevealFlusherInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(RevealFlusher::class, RevealFlusherInterface::class));
		$this->assertTrue(is_subclass_of(RevealFlusher::class, $former));
	}//end testTheFlusherKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, is bound to the flusher and offers only flush().
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheFlusher(): void {
		$contract = new ReflectionClass(RevealFlusherInterface::class);
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['flush'], array_map(static fn ($method): string => $method->getName(), $contract->getMethods()));
		$this->assertSame(RevealFlusher::class, CoreServiceBindings::BINDINGS[RevealFlusherInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheFlusher()
}//end class
