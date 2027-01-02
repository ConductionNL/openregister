<?php

/**
 * The dependent value table on the save path: what it stops, what it lets
 * through, and what it costs a schema that declares none.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\DependentValueListener;
use OCA\OpenRegister\Service\Rules\DependentValueTable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * REQ-REO-005 on the one evaluation point.
 *
 * @package OCA\OpenRegister\Tests\Unit\Listener
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class DependentValueListenerTest extends TestCase {

	/**
	 * A schema whose `resultaat` follows its `zaaktype`.
	 *
	 * @param bool $withTable False for a schema declaring no table at all.
	 *
	 * @return Schema The schema.
	 */
	private function schema(bool $withTable = true): Schema {
		$properties = [
			'zaaktype' => ['type' => 'string', 'enum' => ['bezwaar', 'klacht']],
			'resultaat' => ['type' => 'string', 'enum' => ['gegrond', 'ongegrond', 'verleend']],
		];

		if ($withTable === true) {
			$properties['resultaat'][DependentValueTable::ANNOTATION] = [
				'controlledBy' => 'zaaktype',
				'allowed' => ['bezwaar' => ['gegrond', 'ongegrond']],
			];
		}

		$schema = new Schema();
		$schema->setId(11);
		$schema->setUuid('11111111-1111-1111-1111-111111111111');
		$schema->setSlug('bezwaar');
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	/**
	 * An object entity carrying the given data.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('11111111-1111-1111-1111-111111111111');
		$object->setObject($data);

		return $object;
	}//end entity()

	/**
	 * The listener over a mapper that answers with the given schema.
	 *
	 * @param Schema $schema The schema the mapper answers with.
	 *
	 * @return DependentValueListener The listener.
	 */
	private function listener(Schema $schema): DependentValueListener {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('find')->willReturn($schema);

		return new DependentValueListener(
			tables: new DependentValueTable(),
			lookup: $this->eventSchemaLookup($mapper, $this->createMock(LoggerInterface::class))
		);
	}//end listener()

	/**
	 * A create outside the table is refused, naming both properties.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testACreateOutsideTheTableIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entity(['zaaktype' => 'bezwaar', 'resultaat' => 'verleend']));
		$this->listener($this->schema())->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(DependentValueListener::ERROR_CODE, $event->getErrors()['code']);
		$this->assertStringContainsString('resultaat', $event->getErrors()['message']);
		$this->assertStringContainsString('zaaktype', $event->getErrors()['message']);
	}//end testACreateOutsideTheTableIsRefused()

	/**
	 * A create inside the table proceeds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testACreateInsideTheTableProceeds(): void {
		$event = new ObjectCreatingEvent($this->entity(['zaaktype' => 'bezwaar', 'resultaat' => 'gegrond']));
		$this->listener($this->schema())->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testACreateInsideTheTableProceeds()

	/**
	 * An update that changes only the dependent property is judged against
	 * the zaaktype the object already has.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testAnUpdateIsJudgedAgainstTheStoredControllingValue(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity(['resultaat' => 'verleend']),
			$this->entity(['zaaktype' => 'bezwaar', 'resultaat' => 'gegrond'])
		);
		$this->listener($this->schema())->handle($event);

		$this->assertTrue($event->isPropagationStopped());
	}//end testAnUpdateIsJudgedAgainstTheStoredControllingValue()

	/**
	 * An object naming no schema is let through, and no schema is looked up:
	 * there is no table to judge it against.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testAnObjectWithoutASchemaIsLetThroughWithoutALookup(): void {
		$object = new ObjectEntity();
		$object->setObject(['zaaktype' => 'bezwaar', 'resultaat' => 'verleend']);
		$event = new ObjectCreatingEvent($object);
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->expects($this->never())->method('find');
		$listener = new DependentValueListener(
			tables: new DependentValueTable(),
			lookup: $this->eventSchemaLookup($mapper, $this->createMock(LoggerInterface::class))
		);

		$listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testAnObjectWithoutASchemaIsLetThroughWithoutALookup()

	/**
	 * 🔴 THE REGRESSION OF TASK 5.3, at this gate. A schema declaring no table
	 * is not refused, and the guard never asks the store anything about it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testASchemaWithNoTableIsUntouched(): void {
		$event = new ObjectCreatingEvent($this->entity(['zaaktype' => 'klacht', 'resultaat' => 'verleend']));
		$this->listener($this->schema(withTable: false))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}//end testASchemaWithNoTableIsUntouched()

	/**
	 * The validate-only check answers the refusal in the shape the validate endpoint lists, rule `dependent-value`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public function testCheckListsAValueOutsideTheTable(): void {
		$violations = $this->listener($this->schema())->check(
			object: ['zaaktype' => 'bezwaar', 'resultaat' => 'verleend'],
			schema: $this->schema(),
			existing: null
		);

		$this->assertCount(1, $violations);
		$this->assertSame('resultaat', $violations[0]['property']);
		$this->assertSame('dependent-value', $violations[0]['rule']);
		$this->assertStringContainsString('zaaktype', $violations[0]['message']);
	}//end testCheckListsAValueOutsideTheTable()

	/**
	 * The check judges an update against the stored controlling value, as the save does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public function testCheckJudgesAnUpdateAgainstTheStoredValue(): void {
		$listener = $this->listener($this->schema());
		$stored   = $this->entity(['zaaktype' => 'bezwaar', 'resultaat' => 'gegrond']);

		$this->assertCount(1, $listener->check(object: ['resultaat' => 'verleend'], schema: $this->schema(), existing: $stored));
		$this->assertSame([], $listener->check(object: ['resultaat' => 'ongegrond'], schema: $this->schema(), existing: $stored));
	}//end testCheckJudgesAnUpdateAgainstTheStoredValue()

	/**
	 * A value inside the table, or a schema with no table, gives no refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public function testCheckFindsNothingInsideTheTableOrWithoutOne(): void {
		$this->assertSame([], $this->listener($this->schema())->check(object: ['zaaktype' => 'bezwaar', 'resultaat' => 'gegrond'], schema: $this->schema(), existing: null));
		$this->assertSame([], $this->listener($this->schema(withTable: false))->check(object: ['zaaktype' => 'klacht', 'resultaat' => 'verleend'], schema: $this->schema(withTable: false), existing: null));
	}//end testCheckFindsNothingInsideTheTableOrWithoutOne()

	/**
	 * A check whose guard fails refuses nothing and names the failure, as the save goes ahead then too.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	public function testACheckWhoseGuardFailsRefusesNothing(): void {
		$tables = $this->createMock(\OCA\OpenRegister\Service\Rules\DependentValueTableInterface::class);
		$tables->method('declaresAny')->willReturn(true);
		$tables->method('violations')->willThrowException(new \RuntimeException('table unreadable'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[DependentValueListener] The guard itself failed, allowing the save: table unreadable');
		$listener = new DependentValueListener(
			tables: $tables,
			lookup: $this->eventSchemaLookup($this->createMock(SchemaMapper::class), $logger)
		);

		$this->assertSame([], $listener->check(object: ['zaaktype' => 'bezwaar', 'resultaat' => 'verleend'], schema: $this->schema(), existing: null));
	}//end testACheckWhoseGuardFailsRefusesNothing()

	/**
	 * The guard failing for a reason of its own does not stop the save.
	 *
	 * A table that cannot be read must not become the reason nothing in the
	 * register can be written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testTheGuardFailingDoesNotStopTheSave(): void {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('find')->willThrowException(new \RuntimeException('no schema'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$listener = new DependentValueListener(
			tables: new DependentValueTable(),
			lookup: $this->eventSchemaLookup($mapper, $logger)
		);

		$event = new ObjectCreatingEvent($this->entity(['zaaktype' => 'bezwaar', 'resultaat' => 'verleend']));
		$listener->handle($event);

		$this->assertFalse($event->isPropagationStopped());
	}//end testTheGuardFailingDoesNotStopTheSave()

	/**
	 * The listener is subscribed to BOTH write events.
	 *
	 * 🔴 REQ-REO-004's property at this gate: a create-only subscription would
	 * leave every update unguarded and every test above would still pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testTheListenerIsSubscribedToBothWriteEvents(): void {
		$application = file_get_contents(__DIR__ . '/../../../lib/Listener/SaveRuleListenerRegistrar.php');

		$this->assertIsString($application);
		$this->assertStringContainsString(
			'registerEventListener(ObjectCreatingEvent::class, DependentValueListener::class)',
			$application
		);
		$this->assertStringContainsString(
			'registerEventListener(ObjectUpdatingEvent::class, DependentValueListener::class)',
			$application
		);
	}//end testTheListenerIsSubscribedToBothWriteEvents()

	/**
	 * The schema lookup a listener under test resolves through.
	 */
	private function eventSchemaLookup(SchemaMapperInterface $schemas, LoggerInterface $logger): EventSchemaLookup {
		return new EventSchemaLookup(
			new SchemaCatalog($this->createMock(RegisterMapperInterface::class), $schemas, $this->createMock(MagicMapperInterface::class)),
			$logger
		);
	}
}//end class
