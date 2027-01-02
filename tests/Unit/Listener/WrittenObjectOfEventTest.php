<?php

/**
 * Tests for how three listeners find the written object on an event.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Listener\AggregationCacheInvalidationListener;
use OCA\OpenRegister\Listener\AnnotationNotificationListener;
use OCA\OpenRegister\Listener\FacetCacheInvalidationListener;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationCacheInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCA\OpenRegister\Service\Object\FacetCacheVersion;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Each listener takes the object from getObject(), else from getNewObject(), else none.
 */
#[CoversClass(\OCA\OpenRegister\Listener\AggregationCacheInvalidationListener::class)]
#[CoversClass(\OCA\OpenRegister\Listener\AnnotationNotificationListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\NotificationTrigger::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FacetCacheInvalidationListener::class)]
#[CoversTrait(\OCA\OpenRegister\Listener\WrittenObjectOfEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectTransitionedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionActor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferralOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites::class)]
class WrittenObjectOfEventTest extends TestCase {

	/**
	 * The three listeners.
	 *
	 * @return array<string, object>
	 */
	private function listeners(): array {
		return [
			'facet' => new FacetCacheInvalidationListener($this->createMock(FacetCacheVersion::class)),
			'aggregation' => new AggregationCacheInvalidationListener($this->createMock(AggregationCacheInterface::class)),
			'notification' => new AnnotationNotificationListener(
				$this->createMock(NotificationRulesInterface::class),
				$this->createMock(SchemaMapperInterface::class),
				$this->createMock(ListenerDeferralService::class)
			),
		];
	}

	/**
	 * Every listener finds the same object, or none, on each kind of event.
	 *
	 * @return void
	 */
	public function testEachListenerFindsTheWrittenObject(): void {
		$object = new ObjectEntity();
		$old = new ObjectEntity();
		$odd = new class extends Event {
			/**
			 * Not an object.
			 *
			 * @return string
			 */
			public function getObject(): string {
				return 'x';
			}
		};
		$both = new class ($object, $old) extends Event {
			/**
			 * Hold two objects.
			 *
			 * @param ObjectEntity $first Returned by getObject().
			 * @param ObjectEntity $second Returned by getNewObject().
			 */
			public function __construct(private ObjectEntity $first, private ObjectEntity $second) {
				parent::__construct();
			}

			/**
			 * The first object.
			 *
			 * @return ObjectEntity
			 */
			public function getObject(): ObjectEntity {
				return $this->first;
			}

			/**
			 * The second object.
			 *
			 * @return ObjectEntity
			 */
			public function getNewObject(): ObjectEntity {
				return $this->second;
			}
		};
		$fallsThrough = new class ($object) extends Event {
			/**
			 * Hold the post-write object.
			 *
			 * @param ObjectEntity $after Returned by getNewObject().
			 */
			public function __construct(private ObjectEntity $after) {
				parent::__construct();
			}

			/**
			 * Not an object.
			 *
			 * @return string
			 */
			public function getObject(): string {
				return 'x';
			}

			/**
			 * The post-write object.
			 *
			 * @return ObjectEntity
			 */
			public function getNewObject(): ObjectEntity {
				return $this->after;
			}
		};
		$events = [
			'getObject not an object, getNewObject is' => [$fallsThrough, $object],
			'updating' => [new ObjectUpdatingEvent($object, $old), $object],
			'both getters' => [$both, $object],
			'created' => [new ObjectCreatedEvent($object), $object],
			'updated' => [new ObjectUpdatedEvent($object, $old), $object],
			'deleted' => [new ObjectDeletedEvent($object), $object],
			'transitioned' => [new ObjectTransitionedEvent(object: $object, move: new TransitionMove(action: 'close', from: 'open', to: 'closed'), scope: new RegisterSchemaRef(register: 'r', schema: 's'), actor: new TransitionActor(userId: 'u')), $object],
			'plain' => [new Event(), null],
			'not an object' => [$odd, null],
		];
		foreach ($this->listeners() as $name => $listener) {
			$extract = new \ReflectionMethod($listener, 'extractObject');
			foreach ($events as $kind => [$event, $expected]) {
				$this->assertSame($expected, $extract->invoke($listener, $event), "$name / $kind");
			}
		}
	}
}
