<?php

/**
 * The unique-constraint error code is a contract Core offers, and its former name still works.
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

use OCA\OpenRegister\Kernel\Contracts\Core\UniqueConstraintListenerInterface;
use OCA\OpenRegister\Listener\CoreListenerRegistrar;
use OCA\OpenRegister\Listener\UniqueConstraintListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Listener\UniqueConstraintListener::class)]
class UniqueConstraintContractTest extends TestCase {

	/**
	 * The listener implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheListenerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Listener\\UniqueConstraintListenerInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(UniqueConstraintListener::class, UniqueConstraintListenerInterface::class));
		$this->assertTrue(is_subclass_of(UniqueConstraintListener::class, $former));
		$this->assertSame('unique-constraint-breached', constant($former . '::ERROR_CODE'));
	}//end testTheListenerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts and still binds to the listener.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheListener(): void {
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', (new ReflectionClass(UniqueConstraintListenerInterface::class))->getNamespaceName());
		$this->assertSame('unique-constraint-breached', UniqueConstraintListenerInterface::ERROR_CODE);

		$source = (string) file_get_contents((string) (new ReflectionClass(CoreListenerRegistrar::class))->getFileName());
		$this->assertStringContainsString('use OCA\\OpenRegister\\Kernel\\Contracts\\Core\\UniqueConstraintListenerInterface;', $source);
		$this->assertStringContainsString('UniqueConstraintListenerInterface::class => UniqueConstraintListener::class', $source);
	}//end testTheContractIsACoreContractBoundToTheListener()
}//end class
