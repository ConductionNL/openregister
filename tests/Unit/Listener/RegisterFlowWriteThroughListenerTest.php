<?php

/**
 * Tests RegisterFlowWriteThroughListener (openregister#2905).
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Listener\RegisterFlowWriteThroughListener;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsRun;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsToTable;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Only objects in register `flows`, schema `flow` are copied, on create and update.
 */
class RegisterFlowWriteThroughListenerTest extends TestCase {
	/**
	 * @var MigrateRegisterFlowsToTable&MockObject
	 */
	private MigrateRegisterFlowsToTable&MockObject $copier;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build a listener whose register 7 is `$registerSlug` and schema 9 is `$schemaSlug`.
	 *
	 * @param string $registerSlug The register slug.
	 * @param string $schemaSlug   The schema slug.
	 *
	 * @return RegisterFlowWriteThroughListener The listener.
	 */
	private function listener(string $registerSlug, string $schemaSlug): RegisterFlowWriteThroughListener {
		$this->copier = $this->createMock(MigrateRegisterFlowsToTable::class);
		$register     = new Register();
		$register->setSlug($registerSlug);
		$schema = new Schema();
		$schema->setSlug($schemaSlug);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$this->logger = $this->createMock(LoggerInterface::class);

		return new RegisterFlowWriteThroughListener($this->copier, $registers, $schemas, $this->logger);
	}

	/**
	 * An object in register 7 / schema 9.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function object(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('flow-uuid-1');
		$entity->setRegister('7');
		$entity->setSchema('9');
		$entity->setObject(['name' => 'Register flow', 'nodes' => [['id' => 'a']]]);
		return $entity;
	}

	/**
	 * A flow created in the flows register is copied.
	 *
	 * @return void
	 */
	public function testACreatedRegisterFlowIsCopied(): void {
		$listener = $this->listener('flows', 'flow');
		$this->copier->expects($this->once())->method('copyOne')->willReturn(new MigrateRegisterFlowsRun());

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * An updated register flow is copied from its new state.
	 *
	 * @return void
	 */
	public function testAnUpdatedRegisterFlowIsCopiedFromItsNewState(): void {
		$listener = $this->listener('flows', 'flow');
		$new      = $this->object();
		$this->copier->expects($this->once())->method('copyOne')->with($new)->willReturn(new MigrateRegisterFlowsRun());

		$listener->handle(new ObjectUpdatedEvent($new, $this->object()));
	}

	/**
	 * An object in another register is left alone.
	 *
	 * @return void
	 */
	public function testAnObjectInAnotherRegisterIsNotCopied(): void {
		$listener = $this->listener('credential-broker', 'flow');
		$this->copier->expects($this->never())->method('copyOne');

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * An object of another schema in the flows register is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaInTheFlowsRegisterIsNotCopied(): void {
		$listener = $this->listener('flows', 'brokeredcredential');
		$this->copier->expects($this->never())->method('copyOne');

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * A delete is not a write-through.
	 *
	 * @return void
	 */
	public function testADeleteIsIgnored(): void {
		$listener = $this->listener('flows', 'flow');
		$this->copier->expects($this->never())->method('copyOne');

		$listener->handle(new ObjectDeletedEvent($this->object()));
	}

	/**
	 * A copy that throws is logged with the flow's uuid and swallowed.
	 *
	 * @return void
	 */
	public function testACopyThatThrowsIsLogged(): void {
		$listener = $this->listener('flows', 'flow');
		$this->copier->method('copyOne')->willThrowException(new \RuntimeException('table gone'));
		$this->logger->expects($this->once())->method('warning')
			->with('[RegisterFlowWriteThroughListener] copy of flow-uuid-1 failed: table gone');

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * A copy that reports a failure is logged as left for the next upgrade.
	 *
	 * @return void
	 */
	public function testAFailedCopyIsLoggedForTheNextUpgrade(): void {
		$listener      = $this->listener('flows', 'flow');
		$tally         = new MigrateRegisterFlowsRun();
		$tally->failed = 1;
		$this->copier->method('copyOne')->willReturn($tally);
		$this->logger->expects($this->once())->method('warning')->with(
			'[RegisterFlowWriteThroughListener] flow flow-uuid-1 is in the register but not in the flow table; the next upgrade retries it.'
		);

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}

	/**
	 * An object without a register is left alone.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutARegisterIsNotCopied(): void {
		$listener = $this->listener('flows', 'flow');
		$this->copier->expects($this->never())->method('copyOne');
		$object = $this->object();
		$object->setRegister(null);

		$listener->handle(new ObjectCreatedEvent($object));
	}

	/**
	 * A schema that cannot be found means the object is not a register flow.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIsNotCopied(): void {
		$this->copier = $this->createMock(MigrateRegisterFlowsToTable::class);
		$this->copier->expects($this->never())->method('copyOne');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new \RuntimeException('no schema'));
		$listener = new RegisterFlowWriteThroughListener(
			$this->copier,
			$this->createMock(RegisterMapperInterface::class),
			$schemas,
			$this->createMock(LoggerInterface::class)
		);

		$listener->handle(new ObjectCreatedEvent($this->object()));
	}
}
