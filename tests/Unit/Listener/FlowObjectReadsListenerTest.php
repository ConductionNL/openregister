<?php

/**
 * Unit tests for FlowObjectReadsListener.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\FlowObjectReadsListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * A written or deleted `flow` object starts a new generation of the flow read cache; other objects do not.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowObjectReadsListenerTest extends TestCase {

	/**
	 * The read cache.
	 *
	 * @var FlowReadCache&MockObject
	 */
	private FlowReadCache&MockObject $reads;

	/**
	 * The trigger index.
	 *
	 * @var FlowTriggerMapperInterface&MockObject
	 */
	private FlowTriggerMapperInterface&MockObject $triggers;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->reads    = $this->createMock(FlowReadCache::class);
		$this->triggers = $this->createMock(FlowTriggerMapperInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function listener(string $registerSlug, string $schemaSlug): FlowObjectReadsListener {
		$register = new Register();
		$register->setSlug($registerSlug);
		$schema = new Schema();
		$schema->setSlug($schemaSlug);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		return new FlowObjectReadsListener($this->reads, $registers, $schemas, $this->triggers, $this->logger);
	}//end listener()

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('flow-1');
		$object->setRegister('7');
		$object->setSchema('9');

		return $object;
	}//end object()

	/**
	 * @return array<string, array{Event}>
	 */
	public static function writes(): array {
		return [
			'created' => [new ObjectCreatedEvent(self::object())],
			'updated' => [new ObjectUpdatedEvent(self::object(), self::object())],
			'deleted' => [new ObjectDeletedEvent(self::object())],
		];
	}//end writes()

	/**
	 * Each write of a flow object forgets the held answers.
	 *
	 * @param Event $event The write.
	 *
	 * @return void
	 *
	 * @dataProvider writes
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('writes')]
	public function testAWrittenOrDeletedFlowObjectForgetsTheHeldAnswers(Event $event): void {
		$this->reads->expects(self::once())->method('forget');

		$this->listener('flows', 'flow')->handle($event);
	}//end testAWrittenOrDeletedFlowObjectForgetsTheHeldAnswers()

	public function testAnObjectOfAnotherSchemaKeepsThem(): void {
		$this->reads->expects(self::never())->method('forget');

		$this->listener('flows', 'case')->handle(new ObjectCreatedEvent(self::object()));
	}//end testAnObjectOfAnotherSchemaKeepsThem()

	public function testAFlowSchemaInAnotherRegisterKeepsThem(): void {
		$this->reads->expects(self::never())->method('forget');

		$this->listener('zaken', 'flow')->handle(new ObjectCreatedEvent(self::object()));
	}//end testAFlowSchemaInAnotherRegisterKeepsThem()

	public function testAnObjectWithoutRegisterOrSchemaKeepsThemWithoutALookup(): void {
		$this->reads->expects(self::never())->method('forget');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects(self::never())->method('find');

		$listener = new FlowObjectReadsListener($this->reads, $this->createMock(RegisterMapperInterface::class), $schemas, $this->triggers, $this->logger);
		$listener->handle(new ObjectCreatedEvent(new ObjectEntity()));
	}//end testAnObjectWithoutRegisterOrSchemaKeepsThemWithoutALookup()

	public function testASchemaThatCannotBeReadKeepsThem(): void {
		$this->reads->expects(self::never())->method('forget');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$listener = new FlowObjectReadsListener($this->reads, $this->createMock(RegisterMapperInterface::class), $schemas, $this->triggers, $this->logger);
		$listener->handle(new ObjectCreatedEvent(self::object()));
	}//end testASchemaThatCannotBeReadKeepsThem()

	public function testAnotherEventKeepsThem(): void {
		$this->reads->expects(self::never())->method('forget');

		$this->listener('flows', 'flow')->handle(new Event());
	}//end testAnotherEventKeepsThem()
	public function testADeletedFlowObjectLeavesTheTriggerIndex(): void {
		$this->triggers->expects(self::once())->method('deleteFor')->with('flow-1');

		$this->listener('flows', 'flow')->handle(new ObjectDeletedEvent(self::object()));
	}//end testADeletedFlowObjectLeavesTheTriggerIndex()

	public function testAnUpdatedFlowObjectKeepsItsIndexRows(): void {
		$this->triggers->expects(self::never())->method('deleteFor');

		$this->listener('flows', 'flow')->handle(new ObjectUpdatedEvent(self::object(), self::object()));
	}//end testAnUpdatedFlowObjectKeepsItsIndexRows()

	public function testAnIndexThatCannotBeClearedIsLoggedNotThrown(): void {
		$this->triggers->method('deleteFor')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects(self::once())->method('warning')->with(self::stringContains('flow-1'));

		$this->listener('flows', 'flow')->handle(new ObjectDeletedEvent(self::object()));
	}//end testAnIndexThatCannotBeClearedIsLoggedNotThrown()

	public function testADeletedObjectOfAnotherSchemaKeepsTheIndex(): void {
		$this->triggers->expects(self::never())->method('deleteFor');

		$this->listener('flows', 'case')->handle(new ObjectDeletedEvent(self::object()));
	}//end testADeletedObjectOfAnotherSchemaKeepsTheIndex()
}//end class
