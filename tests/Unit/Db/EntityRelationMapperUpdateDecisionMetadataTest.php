<?php

/**
 * Unit tests for `EntityRelationMapper::updateDecisionMetadata`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests\Unit\Db
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\DecisionMetadataEdit;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\EntityRelationDecisionAudit;
use OCA\OpenRegister\Db\EntityRelationDecisionNotices;
use OCA\OpenRegister\Db\EntityRelationDecisionSinks;
use OCA\OpenRegister\Db\EntityRelationDecisionWriter;
use OCA\OpenRegister\Event\EntityRelationDecisionUpdatedEvent;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for `EntityRelationMapper::updateDecisionMetadata`.
 *
 * Covers the per-spec contract of the audited decision-metadata write
 * path: whitelist enforcement, shape validation, diff-awareness, and
 * audit-trail emission. Inherited `find()` / `update()` are mocked.
 *
 * Carries the task-4.2 (shape validation, persist/rollback ordering) and
 * task-4.3 (audit-trail emission) traceability that the retired
 * FileTextControllerAnonymizeTest held: on `development` the `bases` write path
 * is `updateDecisionMetadata`, not the FileTextController anonymise endpoint
 * (which no longer accepts a `bases` field), so the coverage lives here.
 *
 * @spec openspec/changes/entity-relation-grondslagen/specs/entity-relation-grondslagen/spec.md
 * @spec openspec/changes/entity-relation-grondslagen/tasks.md#task-4.2
 * @spec openspec/changes/entity-relation-grondslagen/tasks.md#task-4.3
 */
class EntityRelationMapperUpdateDecisionMetadataTest extends TestCase {

	private IDBConnection&MockObject $db;

	private AuditTrailMapper&MockObject $auditTrailMapper;

	private IUserSession&MockObject $userSession;

	private IEventDispatcher&MockObject $eventDispatcher;

	private LoggerInterface&MockObject $logger;

	private IUser&MockObject $user;

	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);

		$this->user->method('getUID')->willReturn('alice');
		$this->user->method('getDisplayName')->willReturn('Alice');
	}//end setUp()

	/**
	 * Build a mapper with `update()` (the only concrete inherited write method) mocked.
	 */
	private function mapperWithMockedUpdate(): EntityRelationMapper&MockObject {
		$mapper = $this->getMockBuilder(EntityRelationMapper::class)
			->setConstructorArgs(
				[
					$this->db,
					new EntityRelationDecisionWriter($this->db, new EntityRelationDecisionSinks(new EntityRelationDecisionAudit($this->auditTrailMapper, $this->userSession), new EntityRelationDecisionNotices(new EntityEventPublisher(dispatcher: $this->eventDispatcher), $this->logger))),
				]
			)
			->onlyMethods(['update'])
			->getMock();

		$mapper->method('update')->willReturnArgument(0);

		return $mapper;
	}//end mapperWithMockedUpdate()

	public function testRejectsUnknownField(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();

		$this->auditTrailMapper->expects($this->never())->method('insert');

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessageMatches('/anonymized/');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['anonymized' => true], actingUser: $this->user));
	}//end testRejectsUnknownField()

	public function testRejectsBasesAsNonArray(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();

		$this->auditTrailMapper->expects($this->never())->method('insert');

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessageMatches('/bases shape/');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['bases' => 'uuid-a'], actingUser: $this->user));
	}//end testRejectsBasesAsNonArray()

	public function testRejectsBasesArrayWithNonStringElement(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessageMatches('/bases shape/');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['bases' => ['uuid-a', 42]], actingUser: $this->user));
	}//end testRejectsBasesArrayWithNonStringElement()

	public function testRejectsSkipAnonymizationAsNonBool(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessageMatches('/skipAnonymization shape/');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['skipAnonymization' => 'yes'], actingUser: $this->user));
	}//end testRejectsSkipAnonymizationAsNonBool()

	/**
	 * Characterisation: each shape refusal names its own field and reason.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function refusedShapes(): array {
		return [
			'unknown capacity'              => [['capacity' => 'monarch'], 'capacity', 'unknown_capacity'],
			'unknown decision'              => [['decision' => 'maybe'], 'decision', 'unknown_decision'],
			'release contradicts skip=false' => [['decision' => 'release', 'skipAnonymization' => false], 'decision', 'contradicts_skip_anonymization'],
			'redact contradicts skip=true'  => [['decision' => 'redact', 'skipAnonymization' => true], 'decision', 'contradicts_skip_anonymization'],
			'skip given as a string'        => [['skipAnonymization' => 'yes'], 'skipAnonymization', 'must_be_boolean'],
			'bases with a number'           => [['bases' => ['a', 7]], 'bases', 'must_be_null_or_array_of_strings'],
		];
	}//end refusedShapes()

	#[\PHPUnit\Framework\Attributes\DataProvider('refusedShapes')]
	public function testRefusedShapeNamesFieldAndReason(array $fields, string $field, string $reason): void {
		$mapper = $this->mapperWithMockedUpdate();
		$mapper->expects($this->never())->method('update');

		try {
			$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: new EntityRelation(), fields: $fields, actingUser: $this->user));
			$this->fail('The shape was accepted');
		} catch (CustomValidationException $e) {
			$this->assertSame(['field' => $field, 'reason' => $reason], $e->getErrors());
		}
	}//end testRefusedShapeNamesFieldAndReason()

	/**
	 * Characterisation: a decision that agrees with the skip flag, or the undecided decision, passes the shape checks.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function acceptedDecisions(): array {
		return [
			'release with skip=true'   => [['decision' => 'release', 'skipAnonymization' => true]],
			'redact with skip=false'   => [['decision' => 'redact', 'skipAnonymization' => false]],
			'undecided with skip=true' => [['decision' => 'undecided', 'skipAnonymization' => true]],
			'release alone'            => [['decision' => 'release']],
		];
	}//end acceptedDecisions()

	#[\PHPUnit\Framework\Attributes\DataProvider('acceptedDecisions')]
	public function testAgreeingDecisionPassesShapeChecks(array $fields): void {
		$mapper = $this->mapperWithMockedUpdate();

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: new EntityRelation(), fields: $fields, actingUser: $this->user));

		$this->assertInstanceOf(EntityRelation::class, $result);
	}//end testAgreeingDecisionPassesShapeChecks()

	public function testSemanticNoOpSkipsAuditEmission(): void {
		$relation = new EntityRelation();
		$relation->setBases(['uuid-a']);
		$relation->setSkipAnonymization(true);

		$mapper = $this->mapperWithMockedUpdate();
		$mapper->expects($this->never())->method('update');
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-a'], 'skipAnonymization' => true],
			actingUser: $this->user
		));

		$this->assertSame(['uuid-a'], $result->getBases());
		$this->assertTrue($result->getSkipAnonymization());
	}//end testSemanticNoOpSkipsAuditEmission()

	public function testEmptyBodyIsNoOp(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();

		$mapper->expects($this->never())->method('update');
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: [], actingUser: $this->user));

		$this->assertNull($result->getBases());
		$this->assertFalse($result->getSkipAnonymization());
	}//end testEmptyBodyIsNoOp()

	public function testSettingBasesForFirstTimeEmitsAuditEntry(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$mapper->expects($this->once())->method('update');

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-a']],
			actingUser: $this->user
		));

		$this->assertSame(['uuid-a'], $result->getBases());

		$this->assertNotNull($captured);
		$this->assertSame('entity_relation_decision_updated', $captured->getAction());
		$this->assertSame('alice', $captured->getUser());

		$changed = $captured->getChanged();
		$this->assertSame('openregister_entity_relations', $changed['subjectType']);
		$this->assertSame(42, $changed['subjectId']);
		$this->assertArrayHasKey('bases', $changed['fields']);
		$this->assertSame(['previous' => null, 'new' => ['uuid-a']], $changed['fields']['bases']);
		$this->assertArrayNotHasKey('skipAnonymization', $changed['fields']);
	}//end testSettingBasesForFirstTimeEmitsAuditEntry()

	public function testReplacingBasesAuditsThePreviousBases(): void {
		$relation = new EntityRelation();
		$relation->setId(43);
		$relation->setBases(['uuid-a']);
		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-b']],
			actingUser: $this->user
		));

		$this->assertNotNull($captured);
		$this->assertSame(['previous' => ['uuid-a'], 'new' => ['uuid-b']], $captured->getChanged()['fields']['bases']);
	}//end testReplacingBasesAuditsThePreviousBases()

	/**
	 * An explicit null clears the stored bases, and the audit names both values.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#scenario-explicit-bases-null-clears-the-persisted-value
	 */
	public function testAnExplicitNullClearsTheBasesAndAuditsBothValues(): void {
		$relation = new EntityRelation();
		$relation->setId(44);
		$relation->setBases(['uuid-a']);
		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$captured) {
				$captured = $entry;
				return $entry;
			}
		);

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['bases' => null], actingUser: $this->user));

		$this->assertNull($result->getBases());
		$this->assertNotNull($captured);
		$this->assertSame(['previous' => ['uuid-a'], 'new' => null], $captured->getChanged()['fields']['bases']);
	}//end testAnExplicitNullClearsTheBasesAndAuditsBothValues()

	/**
	 * An explicit empty list replaces stored bases with an empty list, not null.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#scenario-explicit-bases-sets-empty-array
	 */
	public function testAnExplicitEmptyListReplacesTheBasesWithAnEmptyList(): void {
		$relation = new EntityRelation();
		$relation->setId(45);
		$relation->setBases(['uuid-a']);
		$mapper = $this->mapperWithMockedUpdate();
		$this->auditTrailMapper->method('insert')->willReturnArgument(0);

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['bases' => []], actingUser: $this->user));

		$this->assertSame([], $result->getBases());
	}//end testAnExplicitEmptyListReplacesTheBasesWithAnEmptyList()

	/**
	 * Skipping a relation that was already redacted keeps it redacted, and the
	 * audit records the skip flip and nothing else.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#scenario-flipping-skip-to-true-after-anonymise-does-not-retroactively-un-redact
	 */
	public function testSkippingAnAlreadyRedactedRelationKeepsItRedacted(): void {
		$relation = new EntityRelation();
		$relation->setId(46);
		$relation->setAnonymized(true);
		$relation->setSkipAnonymization(false);
		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper->expects($this->once())->method('insert')->willReturnCallback(
			function (AuditTrail $entry) use (&$captured) {
				$captured = $entry;
				return $entry;
			}
		);

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['skipAnonymization' => true], actingUser: $this->user));

		$this->assertTrue($result->getSkipAnonymization());
		$this->assertTrue($result->getAnonymized(), 'the prior redaction is not undone');
		$this->assertNotNull($captured);
		$this->assertSame(['skipAnonymization'], array_keys($captured->getChanged()['fields']), 'only the skip flip is recorded');
	}//end testSkippingAnAlreadyRedactedRelationKeepsItRedacted()

	public function testFlippingSkipEmitsAuditEntry(): void {
		$relation = new EntityRelation();
		$relation->setId(7);
		$relation->setSkipAnonymization(false);

		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['skipAnonymization' => true],
			actingUser: $this->user
		));

		$this->assertTrue($result->getSkipAnonymization());
		$this->assertNotNull($captured);
		$changed = $captured->getChanged();
		$this->assertSame(['previous' => false, 'new' => true], $changed['fields']['skipAnonymization']);
		$this->assertArrayNotHasKey('bases', $changed['fields']);
	}//end testFlippingSkipEmitsAuditEntry()

	public function testPartialChangeOnlyAuditsTheChangedField(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setBases(['uuid-a']);
		$relation->setSkipAnonymization(false);

		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-a'], 'skipAnonymization' => true],
			actingUser: $this->user
		));

		$this->assertNotNull($captured);
		$changed = $captured->getChanged();
		$this->assertArrayNotHasKey('bases', $changed['fields']);
		$this->assertSame(['previous' => false, 'new' => true], $changed['fields']['skipAnonymization']);
	}//end testPartialChangeOnlyAuditsTheChangedField()

	public function testAuditEmissionFailureRollsBackUpdateAndThrows(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$mapper = $this->mapperWithMockedUpdate();

		$this->db->expects($this->once())->method('beginTransaction');
		// Rollback MUST fire when audit insert throws; commit MUST NOT.
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->auditTrailMapper
			->method('insert')
			->willThrowException(new \RuntimeException('audit storage broken'));

		$this->logger->expects($this->atLeastOnce())->method('error');

		$this->expectException(\RuntimeException::class);
		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['skipAnonymization' => true],
			actingUser: $this->user
		));
	}//end testAuditEmissionFailureRollsBackUpdateAndThrows()

	public function testFallsBackToSessionUserWhenActingUserIsNull(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$mapper = $this->mapperWithMockedUpdate();

		$this->userSession->method('getUser')->willReturn($this->user);

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['skipAnonymization' => true]));

		$this->assertNotNull($captured);
		$this->assertSame('alice', $captured->getUser());
	}//end testFallsBackToSessionUserWhenActingUserIsNull()

	public function testRecordsSystemActorWhenNoUserIsAvailable(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$mapper = $this->mapperWithMockedUpdate();

		$this->userSession->method('getUser')->willReturn(null);

		$captured = null;
		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->willReturnCallback(
				function (AuditTrail $entry) use (&$captured) {
					$captured = $entry;
					return $entry;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(relation: $relation, fields: ['skipAnonymization' => true]));

		$this->assertNotNull($captured);
		$this->assertSame('system', $captured->getUser());
	}//end testRecordsSystemActorWhenNoUserIsAvailable()

	public function testDispatchesEventOnSkipAnonymizationFlip(): void {
		$relation = new EntityRelation();
		$relation->setId(99);
		$relation->setSkipAnonymization(false);

		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->eventDispatcher
			->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(
				function (EntityRelationDecisionUpdatedEvent $event) use (&$captured) {
					$captured = $event;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['skipAnonymization' => true],
			actingUser: $this->user
		));

		$this->assertNotNull($captured);
		$this->assertSame(99, $captured->getRelation()->getId());
		$this->assertTrue($captured->isSkipAnonymizationActivated());
		$this->assertSame($this->user, $captured->getActingUser());

		$diff = $captured->getChangedFields();
		$this->assertArrayHasKey('skipAnonymization', $diff);
		$this->assertSame(['previous' => false, 'new' => true], $diff['skipAnonymization']);
	}//end testDispatchesEventOnSkipAnonymizationFlip()

	public function testDispatchesEventOnBasesChange(): void {
		$relation = new EntityRelation();
		$relation->setId(7);

		$mapper = $this->mapperWithMockedUpdate();

		$captured = null;
		$this->eventDispatcher
			->expects($this->once())
			->method('dispatchTyped')
			->willReturnCallback(
				function (EntityRelationDecisionUpdatedEvent $event) use (&$captured) {
					$captured = $event;
				}
			);

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-a']],
			actingUser: $this->user
		));

		$this->assertNotNull($captured);
		// bases change is NOT a skip-flip — the convenience helper must return false.
		$this->assertFalse($captured->isSkipAnonymizationActivated());
		$diff = $captured->getChangedFields();
		$this->assertArrayHasKey('bases', $diff);
		$this->assertSame(['previous' => null, 'new' => ['uuid-a']], $diff['bases']);
	}//end testDispatchesEventOnBasesChange()

	public function testNoEventDispatchedOnSemanticNoOp(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(true);

		$mapper = $this->mapperWithMockedUpdate();

		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['skipAnonymization' => true],
			actingUser: $this->user
		));
	}//end testNoEventDispatchedOnSemanticNoOp()

	public function testReorderedBasesAreSemanticNoOpAndSkipAudit(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setBases(['uuid-a', 'uuid-b']);

		$mapper = $this->mapperWithMockedUpdate();

		// Audit + dispatch + DB writes MUST NOT fire on semantic no-op.
		$this->auditTrailMapper->expects($this->never())->method('insert');
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');
		$this->db->expects($this->never())->method('beginTransaction');

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-b', 'uuid-a']],
			actingUser: $this->user
		));

		// The stored bases order is preserved on no-op (no setBases call).
		$this->assertSame(['uuid-a', 'uuid-b'], $result->getBases());
	}//end testReorderedBasesAreSemanticNoOpAndSkipAudit()

	public function testDuplicateBasesAreSemanticNoOpAgainstUniqueSet(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setBases(['uuid-a', 'uuid-b']);

		$mapper = $this->mapperWithMockedUpdate();
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => ['uuid-a', 'uuid-b', 'uuid-a']],
			actingUser: $this->user
		));

		$this->assertSame(['uuid-a', 'uuid-b'], $result->getBases());
	}//end testDuplicateBasesAreSemanticNoOpAgainstUniqueSet()

	public function testNullVsEmptyArrayBasesAreNotEqual(): void {
		$relation = new EntityRelation();
		$relation->setId(42);
		$relation->setBases(null);

		$mapper = $this->mapperWithMockedUpdate();
		$this->auditTrailMapper->expects($this->once())->method('insert');

		$mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['bases' => []],
			actingUser: $this->user
		));
	}//end testNullVsEmptyArrayBasesAreNotEqual()

	public function testDispatchFailureDoesNotMaskUpdate(): void {
		$relation = new EntityRelation();
		$relation->setId(42);

		$mapper = $this->mapperWithMockedUpdate();

		$this->eventDispatcher
			->method('dispatchTyped')
			->willThrowException(new \RuntimeException('listener exploded'));

		$this->logger->expects($this->atLeastOnce())->method('error');

		// Even though the dispatcher throws, the row update must still
		// succeed and the method must return the updated relation.
		$result = $mapper->updateDecisionMetadata(new DecisionMetadataEdit(
			relation: $relation,
			fields: ['skipAnonymization' => true],
			actingUser: $this->user
		));

		$this->assertTrue($result->getSkipAnonymization());
	}//end testDispatchFailureDoesNotMaskUpdate()

	/**
	 * Linking a decision stores its uuid on the relation.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 */
	public function testLinkDecisionStoresTheUuid(): void {
		$relation = new EntityRelation();
		$mapper = $this->mapperWithMockedUpdate();
		$mapper->expects($this->once())->method('update')->with($this->identicalTo($relation));

		$stored = $mapper->linkDecision(relation: $relation, decisionUuid: 'd-1');

		$this->assertSame('d-1', $stored->getDecisionUuid());
	}//end testLinkDecisionStoresTheUuid()

	public function testTheReleaseFormsAreJudgedTheSameWay(): void {
		$mapper = $this->mapperWithMockedUpdate();
		$this->auditTrailMapper->expects($this->never())->method('insert');

		foreach ([
			fn () => $mapper->updateDecisionMetadata(relation: new EntityRelation(), fields: ['anonymized' => true], actingUser: $this->user),
			fn () => $mapper->updateDecisionMetadata(new EntityRelation(), ['anonymized' => true], $this->user),
		] as $call) {
			try {
				$call();
				$this->fail('An unknown field must be refused in the release form too.');
			} catch (CustomValidationException $refused) {
				$this->assertMatchesRegularExpression('/anonymized/', $refused->getMessage());
			}
		}
	}
	/**
	 * The Files port's form (relation, fields, acting user) writes the stored row it is given, as the edit does.
	 */
	public function testThePortFormWritesTheRowItIsGiven(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(false);
		$mapper = $this->mapperWithMockedUpdate();
		$mapper->expects($this->once())->method('update')->with($this->identicalTo($relation));
		$port = $mapper;
		$this->assertInstanceOf(EntityMentionDecisionsInterface::class, $port);

		$stored = $port->updateDecisionMetadata($relation, ['skipAnonymization' => true], $this->user);

		$this->assertSame($relation, $stored);
		$this->assertTrue($stored->getSkipAnonymization());
	}//end testThePortFormWritesTheRowItIsGiven()

	/**
	 * A relation given through the Kernel contract that is not the stored row is read by its id first.
	 */
	public function testARelationThatIsNotTheRowIsReadByItsId(): void {
		$row = new EntityRelation();
		$mapper = $this->getMockBuilder(EntityRelationMapper::class)
			->setConstructorArgs([$this->db, new EntityRelationDecisionWriter($this->db, new EntityRelationDecisionSinks(new EntityRelationDecisionAudit($this->auditTrailMapper, $this->userSession), new EntityRelationDecisionNotices(new EntityEventPublisher(dispatcher: $this->eventDispatcher), $this->logger)))])
			->onlyMethods(['update', 'find'])
			->getMock();
		$mapper->expects($this->exactly(2))->method('find')->with(7)->willReturn($row);
		$mapper->method('update')->willReturnArgument(0);

		$linked = $mapper->linkDecision(relation: $this->relationWithId(id: 7), decisionUuid: 'd-2');
		$edited = $mapper->updateDecisionMetadata($this->relationWithId(id: 7), ['skipAnonymization' => true], $this->user);

		$this->assertSame($row, $linked);
		$this->assertSame('d-2', $row->getDecisionUuid());
		$this->assertSame($row, $edited);
		$this->assertTrue($row->getSkipAnonymization());
	}//end testARelationThatIsNotTheRowIsReadByItsId()

	/**
	 * A relation through the Kernel contract that is not the stored row.
	 *
	 * @param int $id The relation's id.
	 *
	 * @return EntityRelationInterface
	 */
	private function relationWithId(int $id): EntityRelationInterface {
		return new class ($id) implements EntityRelationInterface {
			public function __construct(private readonly int $id) {
			}

			public function getId(): int {
				return $this->id;
			}

			public function jsonSerialize(): array {
				return ['id' => $this->id];
			}
		};
	}//end relationWithId()
}//end class
