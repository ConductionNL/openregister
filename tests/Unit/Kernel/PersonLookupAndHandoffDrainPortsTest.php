<?php

/**
 * The person lookup API and the handoff drain triggers reach Integrations through its ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Controller\PersonLookupController;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ParkedHandoffDrainInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PersonByBsnLookupInterface;
use OCA\OpenRegister\Listener\HandoffQueueDrainListener;
use OCA\OpenRegister\Service\Handoff\HandoffService;
use OCA\OpenRegister\Service\Handoff\HandoffServiceInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider;
use OCA\OpenRegister\Service\Integration\Providers\BrpPersonProviderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Integrations owns the BRP leaf and the handoff engine and binds their ports in its own wiring.
 */
final class PersonLookupAndHandoffDrainPortsTest extends TestCase {

	public function testTheBrpLeafAnswersThePersonLookupPort(): void {
		$this->assertSame(['lookupByBsn'], get_class_methods(PersonByBsnLookupInterface::class));
		$this->assertTrue(is_subclass_of(BrpPersonProviderInterface::class, PersonByBsnLookupInterface::class));
		$this->assertSame(BrpPersonProvider::class, IntegrationWiring::bindings()[PersonByBsnLookupInterface::class]);
		$this->assertSame(BrpPersonProvider::class, IntegrationWiring::bindings()[BrpPersonProviderInterface::class]);
	}

	public function testTheHandoffEngineAnswersTheDrainPort(): void {
		$this->assertSame(['drainParked'], get_class_methods(ParkedHandoffDrainInterface::class));
		$this->assertTrue(is_subclass_of(HandoffServiceInterface::class, ParkedHandoffDrainInterface::class));
		$this->assertSame(HandoffService::class, IntegrationWiring::bindings()[ParkedHandoffDrainInterface::class]);
	}

	public function testTheCallersTypeAgainstThePorts(): void {
		$this->assertSame(
			PersonByBsnLookupInterface::class,
			(string)(new ReflectionMethod(PersonLookupController::class, '__construct'))->getParameters()[1]->getType()
		);
		$this->assertSame(
			ParkedHandoffDrainInterface::class,
			(string)(new ReflectionMethod(HandoffQueueDrainListener::class, '__construct'))->getParameters()[0]->getType()
		);
	}
}
