<?php

/**
 * Unit tests for ApplicationConfigurationEvents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Event\ApplicationCreatedEvent;
use OCA\OpenRegister\Event\ApplicationDeletedEvent;
use OCA\OpenRegister\Event\ApplicationUpdatedEvent;
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationDeletedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents;
use OCA\OpenRegister\Service\Registers\EntityNarrowing;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each application and configuration lifecycle step dispatches its own typed event carrying the entity.
 */
#[CoversClass(ApplicationConfigurationEvents::class)]
#[UsesClass(EntityNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\Application::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
final class ApplicationConfigurationEventsTest extends TestCase {

	/**
	 * Events dispatched, in order.
	 *
	 * @var array<int, Event>
	 */
	private array $dispatched = [];

	/**
	 * The class under test.
	 *
	 * @var ApplicationConfigurationEvents
	 */
	private ApplicationConfigurationEvents $events;

	/**
	 * Build the events over a recording dispatcher.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->dispatched[] = $event;
			}
		);
		$this->events = new ApplicationConfigurationEvents($dispatcher);
	}

	/**
	 * The one event dispatched, checked for its class.
	 *
	 * @param string $class The event class expected.
	 *
	 * @return Event
	 */
	private function only(string $class): Event {
		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf($class, $this->dispatched[0]);
		return $this->dispatched[0];
	}

	/**
	 * Created, updated and deleted applications dispatch their own event with the entities.
	 *
	 * @return void
	 */
	public function testApplicationEvents(): void {
		$application = new Application();
		$this->events->applicationCreated($application);
		$this->assertSame($application, $this->only(ApplicationCreatedEvent::class)->getApplication());

		$this->dispatched = [];
		$new = new Application();
		$old = new Application();
		$this->events->applicationUpdated($new, $old);
		$updated = $this->only(ApplicationUpdatedEvent::class);
		$this->assertSame($new, $updated->getNewApplication());
		$this->assertSame($old, $updated->getOldApplication());

		$this->dispatched = [];
		$this->events->applicationDeleted($application);
		$this->assertSame($application, $this->only(ApplicationDeletedEvent::class)->getApplication());
	}

	/**
	 * Created, updated and deleted configurations dispatch their own event with the entities.
	 *
	 * @return void
	 */
	public function testConfigurationEvents(): void {
		$configuration = new Configuration();
		$this->events->configurationCreated($configuration);
		$this->assertSame($configuration, $this->only(ConfigurationCreatedEvent::class)->getConfiguration());

		$this->dispatched = [];
		$new = new Configuration();
		$old = new Configuration();
		$this->events->configurationUpdated($new, $old);
		$updated = $this->only(ConfigurationUpdatedEvent::class);
		$this->assertSame($new, $updated->getNewConfiguration());
		$this->assertSame($old, $updated->getOldConfiguration());

		$this->dispatched = [];
		$this->events->configurationDeleted($configuration);
		$this->assertSame($configuration, $this->only(ConfigurationDeletedEvent::class)->getConfiguration());
	}

	/**
	 * An entity of the wrong kind is refused before anything is dispatched.
	 *
	 * @return void
	 */
	public function testAWrongEntityIsRefusedBeforeDispatch(): void {
		try {
			$this->events->applicationCreated(new Configuration());
			$this->fail('A configuration was accepted as an application.');
		} catch (InvalidArgumentException $refused) {
			$this->assertSame([], $this->dispatched);
		}
	}
}
