<?php

/**
 * The presence push is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\PresencePushInterface;
use OCA\OpenRegister\Listener\NotifyPushListener;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The presence push contract sits in the Core contracts under both names.
 */
#[CoversNothing]
class PresencePushContractTest extends TestCase {

	/**
	 * The notify push listener implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheListenerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Listener\\PresencePushInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(NotifyPushListener::class, PresencePushInterface::class));
		$this->assertTrue(is_subclass_of(NotifyPushListener::class, $former));
	}//end testTheListenerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts and offers only pushPresence().
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContract(): void {
		$contract = new ReflectionClass(PresencePushInterface::class);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertSame(['pushPresence'], array_map(static fn ($method): string => $method->getName(), $contract->getMethods()));
	}//end testTheContractIsACoreContract()
}//end class
