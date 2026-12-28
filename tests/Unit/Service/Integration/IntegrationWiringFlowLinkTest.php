<?php

/**
 * The integration map binds the flow link service and the calendar event service it owns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\Core\UserCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedFlowOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectCalendarLinkInterface;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\FlowLinkServiceInterface;
use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationListenerWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationServiceWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationSeamWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationFlowLinkWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationOutboundWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Integration\IntegrationBootWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\FlowLinkPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\FlowLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWiring::class)]
#[UsesClass(\OCA\OpenRegister\Controller\IntegrationControllersRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class IntegrationWiringFlowLinkTest extends TestCase {

	/**
	 * The calendar and flow-link ports are bound by the integration map, not by the flow map.
	 *
	 * @return void
	 */
	public function testTheCalendarAndFlowLinkPortsAreBoundHere(): void {
		$expected = [
			ObjectCalendarLinkInterface::class   => CalendarEventService::class,
			UserCalendarEventsInterface::class   => CalendarEventService::class,
			LinkedFlowOperationsInterface::class => FlowLinkServiceInterface::class,
		];
		foreach ($expected as $contract => $service) {
			$this->assertSame($service, (IntegrationWiring::BINDINGS[$contract] ?? null), $contract);
			$this->assertArrayNotHasKey($contract, FlowWiring::BINDINGS, $contract);
			$this->assertTrue(is_a($service, $contract, true), $contract);
		}
	}//end testTheCalendarAndFlowLinkPortsAreBoundHere()

	/**
	 * The flow link service is wired by the integration map only, not by the
	 * flow map or the integration provider table.
	 *
	 * @return void
	 */
	public function testTheFlowLinkServiceIsWiredHereOnly(): void {
		$context = new RecordingRegistrationContext();
		IntegrationWiring::register(context: $context);
		$flow = new RecordingRegistrationContext();
		FlowWiring::register(context: $flow);

		$this->assertArrayHasKey(FlowLinkService::class, $context->factories);
		$this->assertArrayNotHasKey(FlowLinkService::class, $flow->factories);
		$this->assertArrayNotHasKey(FlowLinkService::class, BuiltinIntegrationServices::FACTORIES);
	}//end testTheFlowLinkServiceIsWiredHereOnly()

	/**
	 * The flow link service reads the same container entries, in the same
	 * order, as its entry in the flow map did.
	 *
	 * @return void
	 */
	public function testTheFlowLinkServiceReadsItsEntriesInOrder(): void {
		$context = new RecordingRegistrationContext();
		IntegrationWiring::register(context: $context);

		$reads     = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$reads) {
				$reads[] = $id;
				return $this->createMock($id);
			}
		);

		$this->assertInstanceOf(FlowLinkService::class, $context->factories[FlowLinkService::class]($container));
		$this->assertSame(
			[
				'OCA\OpenRegister\Db\FlowLinkMapperInterface',
				'OCP\IDBConnection',
				'OCP\App\IAppManager',
				'OCP\IUserSession',
				'OCP\IGroupManager',
				'Psr\Log\LoggerInterface',
			],
			$reads
		);
	}//end testTheFlowLinkServiceReadsItsEntriesInOrder()
}//end class
