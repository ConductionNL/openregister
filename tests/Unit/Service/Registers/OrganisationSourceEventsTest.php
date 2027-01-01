<?php

/**
 * OrganisationSourceEvents: each organisation and source change is announced as its typed event, carrying the entity.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Service\Registers\OrganisationSourceEvents;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-all-entity-mutations-must-dispatch-typed-php-events-via-ieventdispatcher
 */
class OrganisationSourceEventsTest extends TestCase {

	/**
	 * The events dispatched so far.
	 *
	 * @var Event[]
	 */
	private array $dispatched = [];

	private function events(): OrganisationSourceEvents {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->dispatched[] = $event;
		});
		return new OrganisationSourceEvents(dispatcher: $dispatcher);
	}

	public function testOrganisationCreatedAndDeletedCarryTheOrganisation(): void {
		$organisation = new Organisation();
		$events = $this->events();

		$events->organisationCreated($organisation);
		$events->organisationDeleted($organisation);

		$this->assertCount(2, $this->dispatched);
		$this->assertInstanceOf(OrganisationCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($organisation, $this->dispatched[0]->getOrganisation());
		$this->assertInstanceOf(OrganisationDeletedEvent::class, $this->dispatched[1]);
		$this->assertSame($organisation, $this->dispatched[1]->getOrganisation());
	}

	public function testOrganisationUpdatedCarriesTheNewAndTheOldOrganisation(): void {
		$new = new Organisation();
		$old = new Organisation();

		$this->events()->organisationUpdated($new, $old);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(OrganisationUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewOrganisation());
		$this->assertSame($old, $this->dispatched[0]->getOldOrganisation());
	}

	public function testSourceCreatedAndDeletedCarryTheSource(): void {
		$source = new Source();
		$events = $this->events();

		$events->sourceCreated($source);
		$events->sourceDeleted($source);

		$this->assertCount(2, $this->dispatched);
		$this->assertInstanceOf(SourceCreatedEvent::class, $this->dispatched[0]);
		$this->assertSame($source, $this->dispatched[0]->getSource());
		$this->assertInstanceOf(SourceDeletedEvent::class, $this->dispatched[1]);
		$this->assertSame($source, $this->dispatched[1]->getSource());
	}

	public function testSourceUpdatedCarriesTheNewAndTheOldSource(): void {
		$new = new Source();
		$old = new Source();

		$this->events()->sourceUpdated($new, $old);

		$this->assertCount(1, $this->dispatched);
		$this->assertInstanceOf(SourceUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewSource());
		$this->assertSame($old, $this->dispatched[0]->getOldSource());
	}

	public function testASourceAnnouncedAsAnOrganisationIsRefusedBeforeAnythingIsDispatched(): void {
		$events = $this->events();

		try {
			$events->organisationUpdated(new Organisation(), new Source());
			$this->fail('Expected the source to be refused as an organisation.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString(Organisation::class, $e->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}

	public function testAnOrganisationAnnouncedAsASourceIsRefusedBeforeAnythingIsDispatched(): void {
		$this->expectException(InvalidArgumentException::class);

		try {
			$this->events()->sourceDeleted(new Organisation());
		} finally {
			$this->assertSame([], $this->dispatched);
		}
	}

	/**
	 * Each announcement, called with an entity of the other kind.
	 *
	 * @return array<string, array{0: string, 1: array<int, object>}>
	 */
	public static function foreignEntities(): array {
		return [
			'organisation created' => ['organisationCreated', [new Source()]],
			'organisation updated' => ['organisationUpdated', [new Source(), new Organisation()]],
			'organisation deleted' => ['organisationDeleted', [new Source()]],
			'source created' => ['sourceCreated', [new Organisation()]],
			'source updated' => ['sourceUpdated', [new Organisation(), new Source()]],
			'source deleted' => ['sourceDeleted', [new Organisation()]],
		];
	}

	/**
	 * @param string             $method   The announcement to call.
	 * @param array<int, object> $entities The entities it is called with.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('foreignEntities')]
	public function testEveryAnnouncementRefusesAnEntityOfTheOtherKind(string $method, array $entities): void {
		$events = $this->events();

		try {
			$events->$method(...$entities);
			$this->fail('Expected ' . $method . ' to refuse the foreign entity.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringStartsWith('Expected ', $e->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}
}
