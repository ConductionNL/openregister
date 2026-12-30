<?php

/**
 * Which events AggregationThresholdListener takes an object from.
 *
 * Its main test only sends updated and deleted events. A transition carries its
 * object too; an event that offers only a new object is read through that; an
 * event without an object, or an object without a schema, asks nothing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Search\Listener\AggregationThresholdListener;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdEvaluationService;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Listener\AggregationThresholdListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deferral\DeferralOptions::class)]
final class AggregationThresholdListenerEventsTest extends TestCase {

	private static function object(string $schema = 'meldingen'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-9');
		$object->setSchema($schema);
		$object->setRegister('zaken');

		return $object;
	}//end object()

	/**
	 * A listener whose evaluator runs inline (deferral off) and records the object it got.
	 *
	 * @param ObjectEntity|null $evaluated Receives the evaluated object.
	 * @param int               $finds     How often the schema may be looked up.
	 *
	 * @return AggregationThresholdListener
	 */
	private function inlineListener(?ObjectEntity &$evaluated, int $finds = 1): AggregationThresholdListener {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->exactly($finds))->method('find')->willReturn(new Schema());
		$evaluator = $this->createMock(ThresholdEvaluationService::class);
		$evaluator->method('hasThresholdNotifications')->willReturn(true);
		$evaluator->method('evaluateSchema')->willReturnCallback(
			static function (Schema $schema, ObjectEntity $object) use (&$evaluated): void {
				$evaluated = $object;
			}
		);
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(false);
		$deferral->expects($this->never())->method('deferEntry');

		return new AggregationThresholdListener(schemaMapper: $schemas, evaluator: $evaluator, deferral: $deferral);
	}//end inlineListener()

	public function testATransitionEvaluatesItsObject(): void {
		$object = self::object();
		$event  = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn($object);

		$evaluated = null;
		$this->inlineListener($evaluated)->handle($event);

		$this->assertSame($object, $evaluated);
	}//end testATransitionEvaluatesItsObject()

	public function testAnEventOfferingOnlyANewObjectIsReadThroughIt(): void {
		$object = self::object();
		$event  = new class($object) extends Event {
			public function __construct(private readonly ObjectEntity $newObject) {
				parent::__construct();
			}

			public function getObject(): mixed {
				return null;
			}

			public function getNewObject(): ObjectEntity {
				return $this->newObject;
			}
		};

		$evaluated = null;
		$this->inlineListener($evaluated)->handle($event);

		$this->assertSame($object, $evaluated);
	}//end testAnEventOfferingOnlyANewObjectIsReadThroughIt()

	public function testAnEventWithoutAnObjectAsksNothing(): void {
		$evaluated = null;
		$this->inlineListener($evaluated, finds: 0)->handle(new Event());

		$this->assertNull($evaluated);
	}//end testAnEventWithoutAnObjectAsksNothing()

	public function testAnObjectWithoutASchemaAsksNothing(): void {
		$event = $this->createMock(ObjectTransitionedEvent::class);
		$event->method('getObject')->willReturn(self::object(schema: ''));

		$evaluated = null;
		$this->inlineListener($evaluated, finds: 0)->handle($event);

		$this->assertNull($evaluated);
	}//end testAnObjectWithoutASchemaAsksNothing()
}//end class
