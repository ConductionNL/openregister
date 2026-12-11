<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Event\CredentialReferencesEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterLeafProvidersEvent;
use OCA\OpenRegister\Event\ViewAlertCrossedEvent;
use OCA\OpenRegister\Event\ViewCreatedEvent;
use OCA\OpenRegister\Event\ViewDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\ViewAlertInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use PHPUnit\Framework\TestCase;

/**
 * Event getters no test called: the register and view lifecycle events, a crossed view
 * alert, and the leaf providers an app registers.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class EventCarriersDirectTest extends TestCase {

	public function testRegisterEventsCarryTheirRegister(): void {
		$register = new Register();
		$this->assertSame($register, (new RegisterCreatedEvent($register))->getRegister());
		$this->assertSame($register, (new RegisterDeletedEvent($register))->getRegister());
	}//end testRegisterEventsCarryTheirRegister()

	public function testViewEventsCarryTheirView(): void {
		$view = $this->createMock(ViewInterface::class);
		$this->assertSame($view, (new ViewCreatedEvent($view))->getView());
		$this->assertSame($view, (new ViewDeletedEvent($view))->getView());
	}//end testViewEventsCarryTheirView()

	public function testACrossedAlertCarriesTheViewTheAlertAndTheCount(): void {
		$view = $this->createMock(ViewInterface::class);
		$alert = $this->createMock(ViewAlertInterface::class);
		$event = new ViewAlertCrossedEvent($view, $alert, 12);

		$this->assertSame($view, $event->getView());
		$this->assertSame($alert, $event->getAlert());
		$this->assertSame(12, $event->getCount());
	}//end testACrossedAlertCarriesTheViewTheAlertAndTheCount()

	public function testRegisteredLeavesAreListedInOrderWithTheirProvider(): void {
		$event = new RegisterLeafProvidersEvent();
		$this->assertSame([], $event->getLeaves());

		$first = new LeafDescriptor(id: 'mail', label: 'Mail', icon: 'Email');
		$second = new LeafDescriptor(id: 'calendar', label: 'Agenda', icon: 'Calendar');
		$provider = $this->createMock(IntegrationProvider::class);
		$event->registerLeaf($first, $provider);
		$event->registerLeaf($second);

		$this->assertSame(
			[['descriptor' => $first, 'provider' => $provider], ['descriptor' => $second, 'provider' => null]],
			$event->getLeaves()
		);
	}//end testRegisteredLeavesAreListedInOrderWithTheirProvider()

	/**
	 * The credential-references event keeps the credential id and collects the references listeners add.
	 *
	 * @return void
	 */
	public function testCredentialReferencesEventKeepsIdAndCollectsReferences(): void {
		$event = new CredentialReferencesEvent('cred-1');
		$event->addReference('openconnector', 'source 4', 'Zaken API');

		$this->assertSame('cred-1', $event->getCredentialId());
		$this->assertSame([['app' => 'openconnector', 'location' => 'source 4', 'label' => 'Zaken API']], $event->getReferences());
	}
}//end class
