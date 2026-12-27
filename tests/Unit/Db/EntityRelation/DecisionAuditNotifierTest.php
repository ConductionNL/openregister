<?php

declare(strict_types=1);

/**
 * Unit tests for the decision-metadata audit and notification helper.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\EntityRelation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db\EntityRelation;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\DecisionMetadataChange;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelation\DecisionAuditNotifier;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The audit entry names the relation and the changed fields, never the actor's display
 * name; a failing listener is logged and does not throw.
 *
 * @covers \OCA\OpenRegister\Db\EntityRelation\DecisionAuditNotifier
 */
class DecisionAuditNotifierTest extends TestCase
{
	/**
	 * A stored relation with id 42.
	 *
	 * @return EntityRelation
	 */
	private static function relation(): EntityRelation {
		$relation = new EntityRelation();
		$relation->setId(42);
		return $relation;
	}//end relation()

	/**
	 * The audit entry carries the action, the actor's uid, no user name, and the subject plus fields.
	 *
	 * @return void
	 */
	public function testAuditInsertsAnEntryForTheRelationAndItsChangedFields(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice Example');

		$stored = null;
		$audit  = $this->createMock(RetainedAuditRowInterface::class);
		$audit->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$stored): AuditTrail {
				$stored = $entry;
				return $entry;
			}
		);

		$relation = self::relation();
		$notifier = new DecisionAuditNotifier(auditTrailMapper: $audit, sinks: []);
		$notifier->audit(relation: $relation, change: new DecisionMetadataChange(relation: $relation, changedFields: ['decision' => ['old' => null, 'new' => 'accepted']], actingUser: $user));

		$this->assertInstanceOf(AuditTrail::class, $stored);
		$this->assertSame('entity_relation_decision_updated', $stored->getAction());
		$this->assertSame('alice', $stored->getUser());
		$this->assertNull($stored->getUserName());
		$this->assertSame(
			['subjectType' => 'openregister_entity_relations', 'subjectId' => 42, 'fields' => ['decision' => ['old' => null, 'new' => 'accepted']]],
			$stored->getChanged()
		);
	}//end testAuditInsertsAnEntryForTheRelationAndItsChangedFields()

	/**
	 * Without an acting user the entry is written by "system".
	 *
	 * @return void
	 */
	public function testAuditWithoutActingUserNamesSystem(): void {
		$stored = null;
		$audit  = $this->createMock(RetainedAuditRowInterface::class);
		$audit->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$stored): AuditTrail {
				$stored = $entry;
				return $entry;
			}
		);

		$relation = self::relation();
		(new DecisionAuditNotifier(auditTrailMapper: $audit, sinks: []))
			->audit(relation: $relation, change: new DecisionMetadataChange(relation: $relation, changedFields: [], actingUser: null));

		$this->assertSame('system', $stored->getUser());
	}//end testAuditWithoutActingUserNamesSystem()

	/**
	 * Listeners receive the relation, the changed fields and the actor.
	 *
	 * @return void
	 */
	public function testNotifyHandsTheChangeToTheListeners(): void {
		$received = null;
		$events   = $this->createMock(RecordEventsInterface::class);
		$events->expects($this->once())->method('entityRelationDecisionUpdated')->willReturnCallback(
			function (RelationDecisionUpdate $update) use (&$received): void {
				$received = $update;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$relation = self::relation();
		$notifier = new DecisionAuditNotifier(
			auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class),
			sinks: ['events' => $events, 'logger' => $logger]
		);
		$notifier->notify(relation: $relation, change: new DecisionMetadataChange(relation: $relation, changedFields: ['skip' => true], actingUser: null));

		$this->assertSame($relation, $received->relation);
		$this->assertSame(['skip' => true], $received->changedFields);
		$this->assertNull($received->actingUser);
	}//end testNotifyHandsTheChangeToTheListeners()

	/**
	 * A listener that throws is logged with the relation and the changed keys, and does not throw on.
	 *
	 * @return void
	 */
	public function testNotifyLogsAFailingListenerInsteadOfThrowing(): void {
		$events = $this->createMock(RecordEventsInterface::class);
		$events->method('entityRelationDecisionUpdated')->willThrowException(new RuntimeException('listener broke'));

		$logged = null;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->willReturnCallback(
			function ($message, array $context = []) use (&$logged): void {
				$logged = [$message, $context];
			}
		);

		$relation = self::relation();
		(new DecisionAuditNotifier(auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class), sinks: ['events' => $events, 'logger' => $logger]))
			->notify(relation: $relation, change: new DecisionMetadataChange(relation: $relation, changedFields: ['skip' => true, 'bases' => []], actingUser: null));

		$this->assertStringContainsString('Failed to dispatch', $logged[0]);
		$this->assertSame(42, $logged[1]['relation_id']);
		$this->assertSame(['skip', 'bases'], $logged[1]['changedKeys']);
		$this->assertSame('listener broke', $logged[1]['error']);
	}//end testNotifyLogsAFailingListenerInsteadOfThrowing()

	/**
	 * A failed write is logged as rolled back, with the error message.
	 *
	 * @return void
	 */
	public function testWriteFailedLogsTheRollback(): void {
		$logged = null;
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->willReturnCallback(
			function ($message, array $context = []) use (&$logged): void {
				$logged = [$message, $context];
			}
		);

		$relation = self::relation();
		(new DecisionAuditNotifier(auditTrailMapper: $this->createMock(RetainedAuditRowInterface::class), sinks: ['logger' => $logger]))
			->writeFailed(change: new DecisionMetadataChange(relation: $relation, changedFields: ['capacity' => 2], actingUser: null), error: new RuntimeException('deadlock'));

		$this->assertStringContainsString('rolled back', $logged[0]);
		$this->assertSame(['capacity'], $logged[1]['changedKeys']);
		$this->assertSame('deadlock', $logged[1]['error']);
	}//end testWriteFailedLogsTheRollback()
}//end class
