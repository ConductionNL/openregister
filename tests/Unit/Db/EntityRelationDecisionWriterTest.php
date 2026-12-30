<?php

declare(strict_types=1);

/**
 * Unit tests for EntityRelationDecisionWriter: what it stamps, stores, audits and announces.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\DecisionMetadataEdit;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionStore;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityEvents\RecordEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\RelationDecisionUpdate;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\EntityRelationDecisionWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\DecisionMetadataEdit::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelationDecisionNotices::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelationDecisionStore::class)]
class EntityRelationDecisionWriterTest extends TestCase {

	private EntityRelationMapper&MockObject $mapper;

	private IDBConnection&MockObject $db;

	private RetainedAuditRowInterface&MockObject $audit;

	private IUserSession&MockObject $session;

	private RecordEventsInterface&MockObject $events;

	private LoggerInterface&MockObject $logger;

	private IUser&MockObject $alice;

	protected function setUp(): void {
		$this->mapper  = $this->createMock(EntityRelationMapper::class);
		$this->db      = $this->createMock(IDBConnection::class);
		$this->audit   = $this->createMock(RetainedAuditRowInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->events  = $this->createMock(RecordEventsInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->alice   = $this->createMock(IUser::class);
		$this->alice->method('getUID')->willReturn('alice');
		$this->mapper->method('update')->willReturnArgument(0);
	}//end setUp()

	private function writer(): EntityRelationDecisionWriter {
		return new EntityRelationDecisionWriter(
			store: new EntityRelationDecisionStore(mapper: $this->mapper, db: $this->db),
			notices: new EntityRelationDecisionNotices(auditTrailMapper: $this->audit, entityEvents: $this->events),
			userSession: $this->session,
			logger: $this->logger,
		);
	}//end writer()

	private static function relation(): EntityRelation {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setSkipAnonymization(false);
		$relation->resetUpdatedFields();
		return $relation;
	}//end relation()

	/**
	 * Nothing that changes nothing is written, audited or announced.
	 *
	 * @return void
	 */
	public function testAnUnchangedEditWritesNothing(): void {
		$relation = self::relation();
		$this->mapper->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('insert');
		$this->events->expects($this->never())->method('entityRelationDecisionUpdated');

		$result = $this->writer()->apply(edit: new DecisionMetadataEdit(relation: $relation, fields: ['skipAnonymization' => false], actingUser: $this->alice));

		$this->assertSame($relation, $result);
	}//end testAnUnchangedEditWritesNothing()

	/**
	 * A release stamps the decider and audits the subject with the changed fields, inside one transaction.
	 *
	 * @return void
	 */
	public function testAReleaseStampsTheDeciderAndAuditsTheDiff(): void {
		$stored = null;
		$this->audit->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$stored): AuditTrail {
				$stored = $entry;
				return $entry;
			}
		);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');
		$this->events->expects($this->once())->method('entityRelationDecisionUpdated')->with(
			$this->callback(fn (RelationDecisionUpdate $update): bool => $update->actingUser === $this->alice)
		);

		$relation = $this->writer()->apply(
			edit: new DecisionMetadataEdit(relation: self::relation(), fields: ['decision' => EntityRelationInterface::DECISION_RELEASE], actingUser: $this->alice)
		);

		$this->assertSame('alice', $relation->getDecidedBy());
		$this->assertNotNull($relation->getDecidedAt());
		$this->assertSame('alice', $stored->getUser());
		$this->assertNull($stored->getUserName());
		$this->assertSame('entity_relation_decision_updated', $stored->getAction());
		$changed = $stored->getChanged();
		$this->assertSame('openregister_entity_relations', $changed['subjectType']);
		$this->assertSame(42, $changed['subjectId']);
		$this->assertSame(['previous' => false, 'new' => true], $changed['fields']['skipAnonymization']);
	}//end testAReleaseStampsTheDeciderAndAuditsTheDiff()

	/**
	 * A capacity confirmation records who confirmed it, falling back to the session user, without stamping a decider.
	 *
	 * @return void
	 */
	public function testACapacityConfirmationRecordsTheSessionUser(): void {
		$this->session->method('getUser')->willReturn($this->alice);

		$relation = $this->writer()->apply(
			edit: new DecisionMetadataEdit(relation: self::relation(), fields: ['capacity' => 'private'], actingUser: null)
		);

		$this->assertSame('private', $relation->getCapacityApplied());
		$this->assertSame('alice', $relation->getCapacityConfirmedBy());
		$this->assertNull($relation->getDecidedBy());
	}//end testACapacityConfirmationRecordsTheSessionUser()

	/**
	 * A failed audit insert rolls the row back, is logged and is rethrown; no event goes out.
	 *
	 * @return void
	 */
	public function testAFailedAuditRollsBackAndRethrows(): void {
		$this->audit->method('insert')->willThrowException(new RuntimeException('audit down'));
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->events->expects($this->never())->method('entityRelationDecisionUpdated');
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('rolled back'),
			$this->callback(fn (array $context): bool => $context['relation_id'] === 42 && $context['error'] === 'audit down')
		);

		$this->expectException(RuntimeException::class);
		$this->writer()->apply(edit: new DecisionMetadataEdit(relation: self::relation(), fields: ['skipAnonymization' => true], actingUser: $this->alice));
	}//end testAFailedAuditRollsBackAndRethrows()

	/**
	 * A failing listener is logged and the stored change stands.
	 *
	 * @return void
	 */
	public function testAFailingListenerDoesNotUndoTheWrite(): void {
		$this->events->method('entityRelationDecisionUpdated')->willThrowException(new RuntimeException('listener'));
		$this->db->expects($this->once())->method('commit');
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('Failed to dispatch'),
			$this->callback(fn (array $context): bool => $context['changedKeys'] === ['skipAnonymization'] && $context['error'] === 'listener')
		);

		$relation = $this->writer()->apply(edit: new DecisionMetadataEdit(relation: self::relation(), fields: ['skipAnonymization' => true], actingUser: $this->alice));

		$this->assertTrue($relation->getSkipAnonymization());
	}//end testAFailingListenerDoesNotUndoTheWrite()
}//end class
