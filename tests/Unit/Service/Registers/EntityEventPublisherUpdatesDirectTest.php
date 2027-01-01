<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Event\ApplicationUpdatedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * EntityEventPublisher's update events no test dispatched: schema, application, configuration,
 * source and relation-decision updates carry both versions (or the change) to the dispatcher,
 * and a wrong entity type is refused.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Registers\EntityEventPublisher::class)]
#[UsesClass(\OCA\OpenRegister\Db\Application::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Event\ApplicationUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ConfigurationUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\SourceUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registers\EntityNarrowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registers\OrganisationSourceEvents::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registers\RegisterSchemaEvents::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Registers\RelationFlowEvents::class)]
class EntityEventPublisherUpdatesDirectTest extends TestCase {

	/** @var list<Event> */
	private array $dispatched = [];

	private function publisher(): EntityEventPublisher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(function (Event $event): void {
			$this->dispatched[] = $event;
		});
		return new EntityEventPublisher($dispatcher);
	}//end publisher()

	public function testSchemaUpdatedCarriesBothVersions(): void {
		[$new, $old] = [new Schema(), new Schema()];
		$this->publisher()->schemaUpdated($new, $old);

		$this->assertInstanceOf(SchemaUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewSchema());
		$this->assertSame($old, $this->dispatched[0]->getOldSchema());
	}//end testSchemaUpdatedCarriesBothVersions()

	public function testApplicationUpdatedCarriesBothVersions(): void {
		[$new, $old] = [new Application(), new Application()];
		$this->publisher()->applicationUpdated($new, $old);

		$this->assertInstanceOf(ApplicationUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewApplication());
		$this->assertSame($old, $this->dispatched[0]->getOldApplication());
	}//end testApplicationUpdatedCarriesBothVersions()

	public function testConfigurationUpdatedCarriesBothVersions(): void {
		[$new, $old] = [new Configuration(), new Configuration()];
		$this->publisher()->configurationUpdated($new, $old);

		$this->assertInstanceOf(ConfigurationUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewConfiguration());
		$this->assertSame($old, $this->dispatched[0]->getOldConfiguration());
	}//end testConfigurationUpdatedCarriesBothVersions()

	public function testSourceUpdatedCarriesBothVersions(): void {
		[$new, $old] = [new Source(), new Source()];
		$this->publisher()->sourceUpdated($new, $old);

		$this->assertInstanceOf(SourceUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($new, $this->dispatched[0]->getNewSource());
		$this->assertSame($old, $this->dispatched[0]->getOldSource());
	}//end testSourceUpdatedCarriesBothVersions()

	public function testARelationDecisionCarriesTheChangeAndTheActor(): void {
		$relation = new EntityRelation();
		$user     = $this->createMock(IUser::class);
		$this->publisher()->entityRelationDecisionUpdated(new RelationDecisionUpdate($relation, ['status'], $user));

		$this->assertInstanceOf(EntityRelationDecisionUpdatedEvent::class, $this->dispatched[0]);
		$this->assertSame($relation, $this->dispatched[0]->getRelation());
		$this->assertSame(['status'], $this->dispatched[0]->getChangedFields());
		$this->assertSame($user, $this->dispatched[0]->getActingUser());
	}//end testARelationDecisionCarriesTheChangeAndTheActor()

	public function testTheWrongEntityTypeIsRefusedAndNothingIsDispatched(): void {
		$publisher = $this->publisher();

		try {
			$publisher->sourceUpdated(new Application(), new Source());
			$this->fail('A non-source entity must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('Expected', $e->getMessage());
			$this->assertStringContainsString('got ' . Application::class, $e->getMessage());
		}

		$this->assertSame([], $this->dispatched);
	}//end testTheWrongEntityTypeIsRefusedAndNothingIsDispatched()
}//end class
