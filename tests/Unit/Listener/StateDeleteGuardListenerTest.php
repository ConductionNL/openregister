<?php

/**
 * A lifecycle state that declares `refusesDelete: true` refuses the delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCA\OpenRegister\Listener\StateDeleteGuardListener;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
 */
#[CoversClass(\OCA\OpenRegister\Listener\StateDeleteGuardListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\EventSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectDeletingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectLeavingEvent::class)]
final class StateDeleteGuardListenerTest extends TestCase {

	/**
	 * The schema lookup.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The subject.
	 *
	 * @var StateDeleteGuardListener
	 */
	private StateDeleteGuardListener $listener;

	/**
	 * Whether the retention machinery is destroying.
	 *
	 * @var bool
	 */
	private bool $destroying = false;

	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->getMockBuilder(SchemaMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$objectMapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->getMock();
		$this->listener = new StateDeleteGuardListener(
			new EventSchemaLookup(
				new SchemaCatalog($this->createMock(RegisterMapperInterface::class), $this->schemaMapper, $objectMapper),
				$this->createMock(LoggerInterface::class)
			),
			new class($this) implements RetentionDestructionInterface {
				public function __construct(private StateDeleteGuardListenerTest $test) {
				}

				public function run(callable $operation): mixed {
					return $operation();
				}

				public function isRunning(): bool {
					return $this->test->destroying();
				}
			}
		);
	}

	public function destroying(): bool {
		return $this->destroying;
	}

	private function schemaWithStates(array $states): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => ['field' => 'status', 'states' => $states]]);

		return $schema;
	}

	private function deleting(string $status): ObjectDeletingEvent {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setSchema('9');
		$object->setObject(['status' => $status]);

		return new ObjectDeletingEvent(object: $object);
	}

	/**
	 * @spec openspec/specs/object-lifecycle/spec.md#scenario-a-signed-decision-cannot-be-deleted
	 *
	 * @return void
	 */
	public function testAStateThatRefusesDeleteStopsItWithA409AndTheAuthorsWords(): void {
		$this->schemaMapper->method('find')->with('9')->willReturn(
			$this->schemaWithStates(['signed' => ['refusesDelete' => true, 'refusesDeleteMessage' => 'Issue a successor instead.']])
		);

		$event = $this->deleting('signed');
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$errors = $event->getErrors();
		$this->assertSame(StateDeleteGuardListener::ERROR_CODE, $errors['code']);
		$this->assertSame('Issue a successor instead.', $errors['message']);
		$this->assertSame(409, $errors['status']);
		$this->assertSame('signed', $errors['state']);
	}

	public function testItHoldsInsideASystemOperationToo(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithStates(['signed' => ['refusesDelete' => true]]));

		$event = $this->deleting('signed');
		(new SystemOperationContext())->run(fn () => $this->listener->handle($event));

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('An object in state "signed" cannot be deleted.', $event->getErrors()['message']);
	}

	public function testTheRetentionMachineryDestroysAtTheEndOfTheTerm(): void {
		$this->schemaMapper->expects($this->never())->method('find');
		$this->destroying = true;

		$event = $this->deleting('signed');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	public function testAMoveOutOfTheSchemaIsRefusedAsADelete(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithStates(['signed' => ['refusesDelete' => true]]));
		$object = $this->deleting('signed')->getObject();

		$event = new ObjectLeavingEvent(object: $object);
		$this->listener->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}

	public function testAnotherStateLetsTheDeleteThrough(): void {
		$this->schemaMapper->method('find')->willReturn($this->schemaWithStates(['signed' => ['refusesDelete' => true], 'draft' => []]));

		$event = $this->deleting('draft');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	public function testOnlyATrueDeclarationRefuses(): void {
		foreach ([['refusesDelete' => 'true'], ['refusesDelete' => false], ['refusesDelete' => true, 'enabled' => false]] as $block) {
			$this->assertNull(StateDeleteGuardListener::refusingBlock($this->schemaWithStates(['signed' => $block]), ['status' => 'signed']), json_encode($block));
		}

		$this->assertNull(StateDeleteGuardListener::refusingBlock(new Schema(), ['status' => 'signed']), 'no lifecycle, no refusal');
	}

	public function testAnUnknownSchemaLeavesTheDeleteToTheOtherGuards(): void {
		$this->schemaMapper->method('find')->willThrowException(new RuntimeException('gone'));

		$event = $this->deleting('signed');
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	public function testAnObjectWithoutASchemaIsLeftToTheOtherGuards(): void {
		$this->schemaMapper->expects($this->never())->method('find');
		$object = new ObjectEntity();
		$object->setUuid('obj-2');
		$object->setObject(['status' => 'signed']);

		$event = new ObjectDeletingEvent(object: $object);
		$this->listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}

	public function testAnObjectWithoutAStateIsNotRefused(): void {
		$schema = $this->schemaWithStates(['signed' => ['refusesDelete' => true]]);

		foreach ([[], ['status' => ''], ['status' => ['signed']]] as $data) {
			$this->assertNull(StateDeleteGuardListener::refusingBlock($schema, $data), json_encode($data));
		}
	}

	public function testAnotherEventIsIgnored(): void {
		$this->schemaMapper->expects($this->never())->method('find');

		$this->listener->handle(new Event());
	}
}//end class
