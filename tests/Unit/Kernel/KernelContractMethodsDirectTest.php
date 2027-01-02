<?php

/**
 * KernelContractMethodsDirectTest
 *
 * The four lib/Kernel contract methods no test called, on their
 * implementations: ObjectAuditSeal::sealObjectLine and ::chainHashesOf,
 * StoredFlowWriter::startManual and
 * AllEntityEvents::entityRelationDecisionUpdated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\FlowVersionServiceInterface;
use OCA\OpenRegister\Service\Flow\StoredFlowWriter;
use OCA\OpenRegister\Tests\Unit\Support\AllEntityEvents;
use OCP\AppFramework\Db\Entity;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Audit seal, manual flow start and the relation-decision event, called directly.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\StoredFlowWriter::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\OrganisationSourceEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\RegisterSchemaEvents::class)]
#[CoversClass(\OCA\OpenRegister\Service\Registers\RelationFlowEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\EntityNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowPublishOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class KernelContractMethodsDirectTest extends TestCase {

	/**
	 * The sealed line is built from the object as both sides, carries the extra fields and the given uuid, and is inserted.
	 *
	 * @return void
	 */
	public function testSealingWritesOneLineWithTheFieldsAndUuid(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$built = new AuditTrail();
		$built->setChanged(['title' => ['old' => 'a', 'new' => 'b']]);

		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->once())->method('buildEntry')->willReturnCallback(
			static function (AuditedChange $change) use ($object, $built): AuditTrail {
				self::assertSame($object, $change->old);
				self::assertSame($object, $change->new);
				self::assertSame('file.published', $change->action);

				return $built;
			}
		);
		$inserted = null;
		$trails->expects($this->once())->method('insertAuditTrails')->willReturnCallback(
			static function (array $entries) use (&$inserted): array {
				$inserted = $entries;

				return $entries;
			}
		);

		(new ObjectAuditSeal(auditTrails: $trails))->sealObjectLine(
			object: $object,
			action: 'file.published',
			fields: ['digest' => 'sha256:abc'],
			uuid: 'line-9'
		);

		$this->assertSame([$built], $inserted);
		$this->assertSame('line-9', $built->getUuid());
		$this->assertSame(
			['title' => ['old' => 'a', 'new' => 'b'], 'digest' => 'sha256:abc'],
			$built->getChanged()
		);
	}//end testSealingWritesOneLineWithTheFieldsAndUuid()

	/**
	 * An object that is not a stored entity is refused before anything is written.
	 *
	 * @return void
	 */
	public function testSealingAnythingButAStoredObjectIsRefused(): void {
		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->never())->method('insertAuditTrails');

		$this->expectException(InvalidArgumentException::class);
		(new ObjectAuditSeal(auditTrails: $trails))->sealObjectLine(
			object: $this->createMock(ObjectEntityInterface::class),
			action: 'x',
			fields: [],
			uuid: 'u'
		);
	}//end testSealingAnythingButAStoredObjectIsRefused()

	/**
	 * The chain hashes come from the one line with that uuid.
	 *
	 * @return void
	 */
	public function testChainHashesAreReadFromTheLineWithThatUuid(): void {
		$line = new AuditTrail();
		$line->setHash('h2');
		$line->setPreviousHash('h1');

		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->once())->method('findTrail')->willReturnCallback(
			static function (ListQuery $query) use ($line): array {
				self::assertSame(1, $query->limit);
				self::assertSame(['uuid' => 'line-9'], $query->filters);

				return [$line];
			}
		);

		$this->assertSame(
			['hash' => 'h2', 'previousHash' => 'h1'],
			(new ObjectAuditSeal(auditTrails: $trails))->chainHashesOf(uuid: 'line-9')
		);
	}//end testChainHashesAreReadFromTheLineWithThatUuid()

	/**
	 * No line, or a failing read, gives null.
	 *
	 * @return void
	 */
	public function testNoLineOrAFailingReadGivesNull(): void {
		$empty = $this->createMock(AuditTrailMapperInterface::class);
		$empty->method('findTrail')->willReturn([]);
		$this->assertNull((new ObjectAuditSeal(auditTrails: $empty))->chainHashesOf(uuid: 'none'));

		$failing = $this->createMock(AuditTrailMapperInterface::class);
		$failing->method('findTrail')->willThrowException(new RuntimeException('db down'));
		$this->assertNull((new ObjectAuditSeal(auditTrails: $failing))->chainHashesOf(uuid: 'any'));
	}//end testNoLineOrAFailingReadGivesNull()

	/**
	 * A manual start runs the flow through the manual trigger and answers the run uuid.
	 *
	 * @return void
	 */
	public function testAManualStartRunsTheManualTriggerAndAnswersTheRunUuid(): void {
		$run = new FlowRun();
		$run->setUuid('run-42');

		$flows = $this->createMock(FlowServiceInterface::class);
		$flows->expects($this->once())->method('run')
			->with('flow-7', [], [], false, Flow::TRIGGER_MANUAL)
			->willReturn($run);

		$writer = new StoredFlowWriter(
			mapper: $this->createMock(FlowMapperInterface::class),
			versions: $this->createMock(FlowVersionServiceInterface::class),
			flows: $flows,
			validator: $this->createMock(FlowTriggerValidatorInterface::class)
		);

		$this->assertSame('run-42', $writer->startManual(uuid: 'flow-7'));
	}//end testAManualStartRunsTheManualTriggerAndAnswersTheRunUuid()

	/**
	 * The update goes out as one typed event carrying the relation, the changed fields and the user.
	 *
	 * @return void
	 */
	public function testARelationDecisionUpdateDispatchesTheTypedEvent(): void {
		$relation = new EntityRelation();
		$user = $this->createMock(IUser::class);
		$event = null;

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->once())->method('dispatchTyped')->willReturnCallback(
			static function (object $sent) use (&$event): void {
				$event = $sent;
			}
		);

		(new AllEntityEvents(dispatcher: $dispatcher))->entityRelationDecisionUpdated(
			update: new RelationDecisionUpdate(
				relation: $relation,
				changedFields: ['decision' => ['previous' => null, 'new' => 'approved']],
				actingUser: $user
			)
		);

		$this->assertInstanceOf(EntityRelationDecisionUpdatedEvent::class, $event);
		$this->assertSame($relation, $event->getRelation());
		$this->assertSame(['decision' => ['previous' => null, 'new' => 'approved']], $event->getChangedFields());
		$this->assertSame($user, $event->getActingUser());
	}//end testARelationDecisionUpdateDispatchesTheTypedEvent()

	/**
	 * Another entity in place of a relation is refused before anything is dispatched.
	 *
	 * @return void
	 */
	public function testAnythingButARelationIsRefused(): void {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->expects($this->never())->method('dispatchTyped');

		$this->expectException(InvalidArgumentException::class);
		(new AllEntityEvents(dispatcher: $dispatcher))->entityRelationDecisionUpdated(
			update: new RelationDecisionUpdate(relation: new class extends Entity {
			}, changedFields: [], actingUser: null)
		);
	}//end testAnythingButARelationIsRefused()
}//end class
