<?php

/**
 * The public surface: creation validates then authorizes then writes then
 * evaluates; reads are visibility-gated (404, not 403); enable and attach
 * deny before writing with the denial audited; ad-hoc items derive their
 * authorization; a result outside the set is refused naming it; deleting
 * the plan leaves the audit and the mirrored state; two overlapping
 * transitions on different items both succeed with their own audit rows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Exception\CaseTransitionException;
use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\AppPlanWrite;
use OCA\OpenRegister\Service\Case\CaseAnchorReader;
use OCA\OpenRegister\Service\Case\CaseBusinessStateWriter;
use OCA\OpenRegister\Service\Case\CaseCascadeReaders;
use OCA\OpenRegister\Service\Case\CasePlanAuthorizationService;
use OCA\OpenRegister\Service\Case\CasePlanCascade;
use OCA\OpenRegister\Service\Case\CasePlanDefinition;
use OCA\OpenRegister\Service\Case\CasePlanAnchorAccess;
use OCA\OpenRegister\Service\Case\CasePlanBringOver;
use OCA\OpenRegister\Service\Case\CasePlanMechanics;
use OCA\OpenRegister\Service\Case\CasePlanStore;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Case\CasePlanStateMachine;
use OCA\OpenRegister\Service\Case\CaseRealisationService;
use OCA\OpenRegister\Service\Case\CaseSentryEvaluator;
use OCA\OpenRegister\Service\Case\CaseTransitionEffects;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Case\CaseAdHocRequest;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CaseCompletion;
use OCA\OpenRegister\Service\Case\CaseItemTransition;
use OCA\OpenRegister\Service\Case\CasePlanCreation;
use OCA\OpenRegister\Service\Case\CasePlanTrigger;

/**
 * Coverage of CasePlanService over the real machine, cascade, evaluator,
 * authorization and compiler, with the mappers, realiser and object access faked.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanCascade::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanStateMachine::class)]
#[CoversClass(\OCA\OpenRegister\Service\Case\CasePlanAuthorizationService::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItemAudit::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItemAuditMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItemMapper::class)]
#[UsesClass(\OCA\OpenRegister\Event\CaseItemTransitionedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanTransitions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanTree::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseSentryEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseSentryOnPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseSentryMoment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\EventCatalogService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpression::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanEnsurer::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\AppPlanWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseAdHocAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseAdHocRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseCascadeReaders::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseCascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseCascadeStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseDefinitionNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseItemMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseItemTransition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePassState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanAct::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanAnchorAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanBringOver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanCreation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanInsertion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanMechanics::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanProvenance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanTrigger::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CasePlanValidation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseSentryOccasion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseStateChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseStepCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseTransitionCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseTransitionEffects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\Authorization\FailClosedGroups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseCompletion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseEnsureRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseEnsuredHistory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\CaseItemsEnsureRequest::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class CasePlanServiceTest extends TestCase {

	/**
	 * Rows.
	 *
	 * @var FakeCaseItemMapper
	 */
	private FakeCaseItemMapper $items;

	/**
	 * Audit.
	 *
	 * @var RecordingAuditMapper
	 */
	private RecordingAuditMapper $audits;

	/**
	 * Realiser.
	 *
	 * @var CaseRealisationService&MockObject
	 */
	private CaseRealisationService&MockObject $realiser;

	/**
	 * Anchor.
	 *
	 * @var CaseAnchorReader&MockObject
	 */
	private CaseAnchorReader&MockObject $anchor;

	/**
	 * Writer.
	 *
	 * @var CaseBusinessStateWriter&MockObject
	 */
	private CaseBusinessStateWriter&MockObject $writer;

	/**
	 * Task outcomes by realisation uuid.
	 *
	 * @var array<string, string>
	 */
	private array $outcomes = [];

	/**
	 * Fresh collaborators. Groups: alice in demo-behandelaars, bob in
	 * demo-beslissers, boss is admin, `ghost` does not exist.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->items = new FakeCaseItemMapper($this);
		$this->audits = new RecordingAuditMapper($this);
		$this->outcomes = [];
		$this->realiser = $this->createMock(CaseRealisationService::class);
		$this->realiser->method('realise')->willReturnCallback(
			static function (CaseItem $row): void {
				$row->setRealisationKind(CaseItem::REALISATION_NONE);
				if ($row->getPlanItemType() === CaseItem::TYPE_HUMAN_TASK) {
					$row->setRealisationKind(CaseItem::REALISATION_TASK);
					$row->setRealisationUuid('task-for-' . (string)$row->getItemKey());
				}
			}
		);
		$this->realiser->method('terminalOutcome')->willReturnCallback(
			fn (CaseItem $row): ?string => ($this->outcomes[(string)$row->getRealisationUuid()] ?? null)
		);
		$this->anchor = $this->createMock(CaseAnchorReader::class);
		$this->anchor->method('read')->willReturn(['status' => 'open']);
		$this->anchor->method('mayRead')->willReturn(true);
		$this->writer = $this->createMock(CaseBusinessStateWriter::class);
	}//end setUp()

	/**
	 * The service.
	 *
	 * @param IDBConnection|null $db The connection; a stub that is never in a transaction when null.
	 *
	 * @return CasePlanService The service.
	 */
	private function service(?IDBConnection $db = null): CasePlanService {
		if ($db === null) {
			$db = $this->createMock(IDBConnection::class);
			$db->method('inTransaction')->willReturn(false);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'boss');
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $gid): bool => ($uid === 'alice' && $gid === 'demo-behandelaars') || ($uid === 'bob' && $gid === 'demo-beslissers')
		);
		$groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid !== 'ghost');
		$sentries = new CaseSentryEvaluator(catalog: new EventCatalogService());
		$machine = new CasePlanStateMachine(
			store: new CasePlanStore(items: $this->items, audits: $this->audits, db: $db, logger: new NullLogger()),
			effects: new CaseTransitionEffects(realiser: $this->realiser, writer: $this->writer)
		);

		return new CasePlanService(
			store: new CasePlanStore(
				items: $this->items,
				audits: $this->audits,
				db: $db,
				logger: new NullLogger()
			),
			mechanics: new CasePlanMechanics(
				machine: $machine,
				cascade: new CasePlanCascade(machine: $machine, readers: new CaseCascadeReaders(sentries: $sentries, realiser: $this->realiser, anchor: $this->anchor)),
				sentries: $sentries,
				definitions: new CasePlanDefinition(sentries: $sentries)
			),
			anchorAccess: new CasePlanAnchorAccess(
				authorization: new CasePlanAuthorizationService(groupManager: $groups),
				anchor: $this->anchor,
				writer: $this->writer
			),
			bringOver: new CasePlanBringOver()
		);
	}//end service()

	/**
	 * The plan's states by key.
	 *
	 * @param array<string, mixed> $plan A getPlan() result.
	 *
	 * @return array<string, string> key => state.
	 */
	private static function states(array $plan): array {
		$states = [];
		foreach ($plan['items'] as $item) {
			$states[$item['key']] = $item['state'];
		}

		ksort($states);

		return $states;
	}//end states()

	/**
	 * Creating the permit plan enters intake and realises the check, without
	 * any run; reading it needs no run uuid; a stranger who cannot read the
	 * object gets "no such plan".
	 *
	 * @return void
	 */
	public function testCreateEntersThePlanAndReadsAreVisibilityGated(): void {
		$plan = $this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));

		$expected = ['intake' => 'active', 'completeness-check' => 'active', 'application-complete' => 'available', 'assessment' => 'available', 'external-advice' => 'available', 'decide' => 'available', 'run-stage' => 'available'];
		ksort($expected);
		$this->assertSame($expected, self::states($plan));
		$this->assertSame(['demo-behandelaars'], $plan['settings']['authorization']);
		$origins = array_column($plan['items'], 'origin', 'key');
		$this->assertSame(CaseItem::ORIGIN_DISCRETIONARY, $origins['external-advice']);
		$this->assertSame(CaseItem::ORIGIN_DEFINED, $origins['decide']);
		$this->assertSame('->available (import)', $this->audits->trail(1)[0]);
		$this->assertNotEmpty($plan['audit']);
		foreach ($plan['items'] as $item) {
			$this->assertNull($item['flowUuid'], 'No run, no flow: the plan stands on the object alone.');
		}

		try {
			$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
			$this->fail('one plan per object');
		} catch (CaseValidationException $refusal) {
			$this->assertInstanceOf(\OCA\OpenRegister\Exception\CasePlanExistsException::class, $refusal, 'An existing plan is told apart by type.');
			$this->assertStringContainsString('already has a case plan', $refusal->getMessage());
		}

		$this->anchor = $this->createMock(CaseAnchorReader::class);
		$this->anchor->method('mayRead')->willReturn(false);
		try {
			$this->service()->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'stranger');
			$this->fail('invisible reads as absent');
		} catch (DoesNotExistException) {
			$this->addToAssertionCount(1);
		}

		$this->assertCount(7, $this->service()->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'boss')['items'], 'An administrator sees it regardless.');
		$this->expectException(DoesNotExistException::class);
		$this->service()->getPlan(objectUuid: 'no-plan', uid: 'boss');
	}//end testCreateEntersThePlanAndReadsAreVisibilityGated()

	/**
	 * Creation is refused at the boundary before anything is written: an
	 * unknown event, and a caller who could not administer the plan.
	 *
	 * @return void
	 */
	public function testCreationRefusesBeforeWriting(): void {
		$bad = CasePlanDefinitionTest::permitDefinition();
		$bad['items'][0]['entryCriteria'] = [['on' => ['event' => 'case.item.started']]];
		try {
			$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: $bad, actor: 'alice'));
			$this->fail('unknown event');
		} catch (CaseValidationException $refusal) {
			$this->assertStringContainsString("'case.item.started'", $refusal->getMessage());
		}

		try {
			$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'bob'));
			$this->fail('bob does not hold the root authorization');
		} catch (CaseAccessDeniedException) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame([], $this->items->rows, 'No plan item was created.');
		$this->assertSame([], $this->audits->entries);
	}//end testCreationRefusesBeforeWriting()

	/**
	 * A process task whose key binds no flow refuses the plan's creation,
	 * naming the item, and nothing is written.
	 *
	 * @return void
	 * @spec openspec/specs/flow-cases/spec.md#scenario-a-process-task-without-a-flow-is-refused
	 */
	public function testAProcessTaskWithoutAFlowIsRefusedAtCreation(): void {
		$bad = CasePlanDefinitionTest::permitDefinition();
		$bad['items'][] = ['key' => 'advies', 'type' => CaseItem::TYPE_PROCESS_TASK, 'name' => 'Advies'];
		try {
			$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: $bad, actor: 'alice'));
			$this->fail('a process task without a flow must be refused');
		} catch (CaseValidationException $refusal) {
			$this->assertStringContainsString("'advies' is a process task and names no flow", $refusal->getMessage());
		}

		$this->assertSame([], $this->items->rows, 'No plan item was created.');
		$this->assertSame([], $this->audits->entries);
	}//end testAProcessTaskWithoutAFlowIsRefusedAtCreation()

	/**
	 * Enable: a non-member is denied with the denial audited and nothing
	 * else written; an unresolvable role denies; a member enables, the item
	 * starts, and the enableable query reflects it.
	 *
	 * @return void
	 */
	public function testEnableIsAuthorizedFailClosedAndAudited(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		// Reach assessment: the check completes.
		$this->outcomes['task-for-completeness-check'] = CaseItem::STATE_COMPLETED;
		$service->evaluate(objectUuid: CaseFixtures::OBJECT, uid: 'alice');
		$this->assertSame('active', self::states($service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'))['assessment']);

		$advice = $this->items->findByUuid('item-5');
		$this->assertSame('external-advice', $advice->getItemKey());
		$enableable = $service->enableableItems(objectUuid: CaseFixtures::OBJECT, uid: 'alice');
		$this->assertSame(['external-advice'], array_column($enableable, 'key'));

		$before = count($this->audits->entries);
		try {
			$service->enableDiscretionary(itemUuid: 'item-5', uid: 'alice');
			$this->fail('alice is a behandelaar, the item wants beslissers');
		} catch (CaseAccessDeniedException) {
			$this->addToAssertionCount(1);
		}

		$this->assertSame(CaseItem::STATE_AVAILABLE, $advice->getState());
		$this->assertCount($before + 1, $this->audits->entries, 'Exactly the denial was recorded.');
		$denial = $this->audits->entries[$before];
		$this->assertFalse($denial->getAuthorized());
		$this->assertSame('alice', $denial->getActor());
		$this->assertSame(CaseItem::STATE_ENABLED, $denial->getToState());

		$advice->setAuthorizationRules(['role:ghost']);
		try {
			$service->enableDiscretionary(itemUuid: 'item-5', uid: 'bob');
			$this->fail('indeterminate role');
		} catch (CaseAccessDeniedException $refusal) {
			$this->assertStringContainsString("'ghost'", $refusal->getMessage());
		}

		$advice->setAuthorizationRules(['demo-beslissers']);
		$enabled = $service->enableDiscretionary(itemUuid: 'item-5', uid: 'bob');
		$this->assertSame(CaseItem::STATE_ACTIVE, $enabled->getState(), 'Enabled, then started by the evaluation.');
		$this->assertSame('task-for-external-advice', $enabled->getRealisationUuid());
		$authorized = array_values(array_filter($this->audits->findForItem(5), static fn (CaseItemAudit $entry): bool => $entry->getAuthorized() === true));
		$this->assertSame(
			['->available (import)', 'available->enabled (user)', 'enabled->active (user)'],
			array_map(static fn (CaseItemAudit $entry): string => sprintf('%s->%s (%s)', (string)$entry->getFromState(), (string)$entry->getToState(), (string)$entry->getCause()), $authorized)
		);
		$this->assertCount(2, array_filter($this->audits->findForItem(5), static fn (CaseItemAudit $entry): bool => $entry->getAuthorized() === false), 'Both denials are on record.');
		$this->assertSame([], $service->enableableItems(objectUuid: CaseFixtures::OBJECT, uid: 'alice'));

		// A non-discretionary item is refused as not enableable, once the
		// caller (alice holds the root rules) is past authorization.
		$this->expectException(CaseValidationException::class);
		$service->enableDiscretionary(itemUuid: 'item-6', uid: 'alice');
	}//end testEnableIsAuthorizedFailClosedAndAudited()

	/**
	 * An ad-hoc item whose insert fails rolls its transaction back and the failure reaches the caller; nothing is committed.
	 *
	 * @return void
	 */
	public function testAFailedAdHocInsertRollsBack(): void {
		$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		$rows = $this->items->rows;
		$this->items = new class($this) extends FakeCaseItemMapper {
			public function insert(\OCP\AppFramework\Db\Entity $entity): CaseItem {
				throw new \RuntimeException('disk full');
			}
		};
		$this->items->rows = $rows;

		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(false);
		$db->expects($this->once())->method('beginTransaction');
		$db->expects($this->never())->method('commit');
		$db->expects($this->once())->method('rollBack');

		try {
			$this->service(db: $db)->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'visit', 'type' => 'humanTask', 'parent' => 'intake'], actor: 'alice'));
			$this->fail('the insert failure must reach the caller');
		} catch (\RuntimeException $failure) {
			$this->assertSame('disk full', $failure->getMessage());
		}

		$this->assertSame($rows, $this->items->rows);
	}//end testAFailedAdHocInsertRollsBack()

	/**
	 * Attach: an ad-hoc item under the active stage is created, entered and
	 * realised, inheriting the stage's authorization; a stranger is refused
	 * with the denial on the parent; a self-declared authorization is refused;
	 * a non-active parent is refused; no definition changes.
	 *
	 * @return void
	 */
	public function testAttachAdHocDerivesAuthorizationAndEntersAtOnce(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		$definitionRows = count($this->items->rows);

		try {
			$service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'visit', 'type' => 'humanTask', 'parent' => 'intake'], actor: 'stranger'));
			$this->fail('stranger');
		} catch (CaseAccessDeniedException) {
			$last = end($this->audits->entries);
			$this->assertFalse($last->getAuthorized());
			$this->assertSame(1, $last->getCaseItemId(), 'The denial is recorded on the parent stage.');
		}

		try {
			$service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'visit', 'type' => 'humanTask', 'parent' => 'intake', 'authorization' => []], actor: 'alice'));
			$this->fail('cannot declare itself unguarded');
		} catch (CaseValidationException $refusal) {
			$this->assertStringContainsString('cannot declare its own authorization', $refusal->getMessage());
		}

		foreach ([['parent' => 'assessment'], ['parent' => 'completeness-check'], ['parent' => 'nope'], ['key' => 'intake']] as $bad) {
			try {
				$service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: array_merge(['key' => 'visit', 'type' => 'humanTask', 'parent' => 'intake'], $bad), actor: 'alice'));
				$this->fail('refused: ' . json_encode($bad));
			} catch (CaseValidationException) {
				$this->addToAssertionCount(1);
			}
		}

		$this->assertCount($definitionRows, $this->items->rows, 'Nothing was written by the refusals.');

		$visit = $service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'visit', 'type' => 'humanTask', 'name' => 'Locatiebezoek', 'parent' => 'intake', 'required' => false, 'candidateUsers' => ['alice']], actor: 'alice'));
		$this->assertSame(CaseItem::ORIGIN_ADHOC, $visit->getOrigin());
		$this->assertNull($visit->getDefinitionItemKey());
		$this->assertNull($visit->getAuthorizationRules(), 'Derived, not declared.');
		$this->assertSame(1, $visit->getParentItemId());
		$this->assertSame(CaseItem::STATE_ACTIVE, $visit->getState(), 'Entered and realised at once.');
		$this->assertSame('task-for-visit', $visit->getRealisationUuid());
		$this->assertSame(['->available (user)', 'available->active (sentry)'], $this->audits->trail((int)$visit->getId()));
		$this->assertCount($definitionRows + 1, $this->items->rows);

		// A root-level ad-hoc item derives from the plan root.
		$rootLevel = $service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'note', 'type' => 'milestone', 'name' => 'Notitie'], actor: 'alice'));
		$this->assertNull($rootLevel->getParentItemId());
		$this->assertSame(CaseItem::STATE_COMPLETED, $rootLevel->getState(), 'A root milestone with no criteria completes at once.');

		$this->expectException(DoesNotExistException::class);
		$service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: 'no-plan', data: ['key' => 'x', 'type' => 'milestone'], actor: 'alice'));
	}//end testAttachAdHocDerivesAuthorizationAndEntersAtOnce()

	/**
	 * Spec scenario: a plan whose items carry no run reference is read and transitioned like any other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#scenario-a-case-plan-exists-without-any-flow-run
	 */
	public function testACasePlanWithoutAnyFlowRunIsReadAndTransitioned(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));

		$plan = $service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice');
		foreach ($this->items->findByObject(CaseFixtures::OBJECT) as $item) {
			$this->assertNull($item->getFlowUuid(), 'the items carry no run reference');
		}

		$this->assertSame('available', self::states($plan)['application-complete']);

		$done = $service->transition(transition: new CaseItemTransition(itemUuid: 'item-3', to: CaseItem::STATE_COMPLETED, actor: 'alice', reason: 'compleet'));

		$this->assertSame(CaseItem::STATE_COMPLETED, $done->getState());
		$this->assertSame('completed', self::states($service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'))['application-complete'], 'the read after the transition is whole');
		$trail = $this->audits->trail(3);
		$this->assertSame('available->completed (user)', end($trail));
	}//end testACasePlanWithoutAnyFlowRunIsReadAndTransitioned()

	/**
	 * Spec scenario: deleting the plan leaves the status it mirrored onto the object as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#scenario-removing-the-plan-does-not-rewrite-history
	 */
	public function testRemovingThePlanDoesNotRewriteTheMirroredStatus(): void {
		$writes = [];
		$this->writer->method('mirrorStatus')->willReturnCallback(
			static function (CaseItem $milestone) use (&$writes): bool {
				$writes[] = 'status:' . $milestone->getItemKey();

				return true;
			}
		);
		$this->writer->method('mirrorResult')->willReturnCallback(
			static function (CaseItem $row, string $result) use (&$writes): bool {
				$writes[] = 'result:' . $result;

				return true;
			}
		);
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		$service->transition(transition: new CaseItemTransition(itemUuid: 'item-3', to: CaseItem::STATE_COMPLETED, actor: 'alice', reason: 'compleet'));
		$this->assertSame(['status:application-complete'], $writes, 'the milestone mirrored its status onto the object');

		$service->deletePlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice');

		$this->assertSame(['status:application-complete'], $writes, 'deleting the plan writes nothing to the object');
		$this->assertSame([], $this->items->findByObject(CaseFixtures::OBJECT), 'the plan items are gone');
	}//end testRemovingThePlanDoesNotRewriteTheMirroredStatus()

	/**
	 * Two overlapping transitions on different items both succeed with their
	 * own audit rows; a user transition is authorized; an illegal one is refused.
	 *
	 * @return void
	 */
	public function testTransitionsOnDifferentItemsDoNotClobberEachOther(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		$visitA = $service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'a', 'type' => 'humanTask', 'parent' => 'intake', 'required' => false], actor: 'alice'));
		$visitB = $service->attachAdHoc(request: new CaseAdHocRequest(objectUuid: CaseFixtures::OBJECT, data: ['key' => 'b', 'type' => 'humanTask', 'parent' => 'intake', 'required' => false], actor: 'alice'));

		// Both read as active, then both complete "at the same time": each
		// conditional update sees its own row still active.
		$this->realiser->expects($this->exactly(2))->method('terminate');
		$doneA = $service->transition(transition: new CaseItemTransition(itemUuid: (string)$visitA->getUuid(), to: CaseItem::STATE_COMPLETED, actor: 'alice', reason: 'done a'));
		$doneB = $service->transition(transition: new CaseItemTransition(itemUuid: (string)$visitB->getUuid(), to: CaseItem::STATE_COMPLETED, actor: 'alice', reason: 'done b'));
		$this->assertSame(CaseItem::STATE_COMPLETED, $doneA->getState());
		$this->assertSame(CaseItem::STATE_COMPLETED, $doneB->getState());
		// Into variables first: end() takes its argument by reference, and
		// handing it a function's return value raises "Only variables should
		// be passed by reference" on every run of this test.
		$trailA = $this->audits->trail((int)$visitA->getId());
		$trailB = $this->audits->trail((int)$visitB->getId());
		$this->assertSame('active->completed (user)', end($trailA));
		$this->assertSame('active->completed (user)', end($trailB));
		$this->assertSame('done b', $this->audits->findForItem((int)$visitB->getId())[2]->getReason());

		try {
			$service->transition(transition: new CaseItemTransition(itemUuid: 'item-3', to: CaseItem::STATE_ACTIVE, actor: 'alice'));
			$this->fail('a milestone cannot become active');
		} catch (CaseTransitionException) {
			$this->addToAssertionCount(1);
		}

		try {
			$service->transition(transition: new CaseItemTransition(itemUuid: 'item-3', to: 'paused', actor: 'alice'));
			$this->fail('not a state');
		} catch (CaseValidationException) {
			$this->addToAssertionCount(1);
		}

		$this->expectException(CaseAccessDeniedException::class);
		$service->transition(transition: new CaseItemTransition(itemUuid: 'item-3', to: CaseItem::STATE_COMPLETED, actor: 'stranger'));
	}//end testTransitionsOnDifferentItemsDoNotClobberEachOther()

	/**
	 * Completing the case: a result outside the set is refused naming the set;
	 * an open required root item refuses; otherwise the result is mirrored.
	 * Deleting leaves the audit and mirrors nothing.
	 *
	 * @return void
	 */
	public function testCompleteCaseConstrainsTheResultAndDeleteLeavesTheAudit(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));

		try {
			$service->completeCase(completion: new CaseCompletion(objectUuid: CaseFixtures::OBJECT, result: 'misschien', actor: 'alice'));
			$this->fail('outside the set');
		} catch (CaseValidationException $refusal) {
			$this->assertStringContainsString('[verleend, geweigerd]', $refusal->getMessage());
		}

		try {
			$service->completeCase(completion: new CaseCompletion(objectUuid: CaseFixtures::OBJECT, result: 'verleend', actor: 'alice'));
			$this->fail('intake is still open');
		} catch (CaseValidationException $refusal) {
			$this->assertStringContainsString("'intake'", $refusal->getMessage());
		}

		// Finish the work: check, then decide.
		$this->outcomes['task-for-completeness-check'] = CaseItem::STATE_COMPLETED;
		$this->outcomes['task-for-decide'] = CaseItem::STATE_COMPLETED;
		$service->evaluate(objectUuid: CaseFixtures::OBJECT, uid: 'alice');
		$this->writer->expects($this->once())->method('mirrorResult')->with($this->anything(), 'verleend')->willReturn(true);
		$finished = $service->completeCase(completion: new CaseCompletion(objectUuid: CaseFixtures::OBJECT, result: 'verleend', actor: 'alice'));
		$this->assertSame('verleend', $finished['result']);
		$this->assertSame('completed', self::states($finished)['assessment']);
		$this->assertSame('available', self::states($finished)['run-stage'], 'Optional and never admitted: not in the way.');

		try {
			$service->completeCase(completion: new CaseCompletion(objectUuid: CaseFixtures::OBJECT, result: 'verleend', actor: 'bob'));
			$this->fail('bob may not administer');
		} catch (CaseAccessDeniedException) {
			$this->addToAssertionCount(1);
		}

		$auditRows = count($this->audits->entries);
		$this->assertSame(7, $service->deletePlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'));
		$this->assertCount($auditRows, $this->audits->entries, 'The audit outlives the rows.');
		$this->writer->expects($this->never())->method('mirrorStatus');

		foreach (['completeCase', 'deletePlan'] as $verb) {
			try {
				$verb === 'completeCase'
					? $service->completeCase(completion: new CaseCompletion(objectUuid: 'nope', result: 'x', actor: 'boss'))
					: $service->deletePlan(objectUuid: 'nope', uid: 'boss');
				$this->fail("$verb on no plan");
			} catch (DoesNotExistException) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testCompleteCaseConstrainsTheResultAndDeleteLeavesTheAudit()

	/**
	 * The listener entry points: a task ending evaluates the plans it
	 * realised; an object event evaluates only objects with a live plan; the
	 * cross-case listing is an administrator's read with a datastore total.
	 *
	 * @return void
	 */
	public function testEventEntryPointsAndTheStuckQuery(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));

		$this->outcomes['task-for-completeness-check'] = CaseItem::STATE_COMPLETED;
		$service->onRealisationTerminal(taskUuid: 'task-for-completeness-check');
		$this->assertSame('completed', self::states($service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'))['completeness-check']);
		$service->onRealisationTerminal(taskUuid: 'unknown-task');

		// An object on-part: run-stage waits for json.automate; the event brings it.
		$this->anchor = $this->createMock(CaseAnchorReader::class);
		$this->anchor->method('read')->willReturn(['automate' => true]);
		$this->anchor->method('mayRead')->willReturn(true);
		$service = $this->service();
		$service->onObjectEvent(trigger: new CasePlanTrigger(objectUuid: 'object-without-plan', event: 'object.updated', payload: []));
		$service->onObjectEvent(trigger: new CasePlanTrigger(objectUuid: CaseFixtures::OBJECT, event: 'object.updated', payload: ['automate' => true]));
		$this->assertSame('active', self::states($service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'))['run-stage']);

		$page = $service->findStuck(query: new ListQuery(limit: 1, offset: 0, filters: ['type' => CaseItem::TYPE_HUMAN_TASK, 'state' => CaseItem::STATE_ACTIVE]), uid: 'boss');
		$this->assertSame(1, $page['total'], 'decide is the one active human item.');
		$this->assertSame('decide', $page['results'][0]['key']);
		$this->assertSame(1, $page['limit']);

		$this->expectException(CaseAccessDeniedException::class);
		$service->findStuck(query: new ListQuery(limit: 25, offset: 0, filters: ['type' => null, 'state' => null]), uid: 'alice');
	}//end testEventEntryPointsAndTheStuckQuery()

	/**
	 * A failing event-driven evaluation is logged, never rethrown into the event.
	 *
	 * @return void
	 */
	public function testEventDrivenEvaluationFailuresAreSwallowed(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		$this->audits->failNext = true;
		$this->outcomes['task-for-completeness-check'] = CaseItem::STATE_COMPLETED;
		$service->onRealisationTerminal(taskUuid: 'task-for-completeness-check');
		// The in-memory fake has no rollback, so the row itself is not the
		// evidence; the audit is: the failed append left no completion entry,
		// and the failure never reached the caller.
		$completions = array_filter($this->audits->findForItem(2), static fn (CaseItemAudit $entry): bool => $entry->getToState() === CaseItem::STATE_COMPLETED);
		$this->assertSame([], $completions);
	}//end testEventDrivenEvaluationFailuresAreSwallowed()
	/**
	 * An app's own code acts without a session as `system:<app>`: it creates
	 * and reads a plan nobody could see by visibility, the audit names the
	 * app, and a malformed app id is refused. The user verbs keep refusing a
	 * missing identity.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-in-process-callers-act-as-a-named-app
	 *
	 * @return void
	 */
	public function testSystemCallersActAsANamedApp(): void {
		$this->anchor = $this->createMock(CaseAnchorReader::class);
		$this->anchor->method('read')->willReturn(['status' => 'open']);
		$this->anchor->method('mayRead')->willReturn(false);

		$plan = $this->service()->createPlanAsSystem(
			write: new AppPlanWrite(
				anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1),
				definition: CasePlanDefinitionTest::permitDefinition(),
				app: 'dossiq'
			)
		);
		$this->assertCount(7, $plan['items']);
		$this->assertSame('system:dossiq', $this->audits->findForItem(1)[0]->getActor());
		$this->assertCount(7, $this->service()->getPlanAsSystem(objectUuid: CaseFixtures::OBJECT, app: 'dossiq')['items']);

		foreach (['', 'Dossiq', 'dos:siq', 'dos siq'] as $bad) {
			try {
				$this->service()->getPlanAsSystem(objectUuid: CaseFixtures::OBJECT, app: $bad);
				$this->fail('app id refused: ' . $bad);
			} catch (CaseValidationException $refusal) {
				$this->assertStringContainsString('app id', $refusal->getMessage());
			}
		}

		try {
			$this->service()->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: 'other-object', registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: null));
			$this->fail('a null identity stays refused on the user verb');
		} catch (CaseAccessDeniedException $denied) {
			$this->assertStringContainsString('no acting identity', $denied->getMessage());
		}

		$this->expectException(DoesNotExistException::class);
		$this->service()->getPlanAsSystem(objectUuid: 'no-plan', app: 'dossiq');
	}//end testSystemCallersActAsANamedApp()

	/**
	 * ensureItems brings a plan over with its recorded states as the named
	 * app and runs no cascade: an imported active stage does not enter its
	 * children.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 *
	 * @return void
	 */
	public function testEnsureItemsBringsAPlanOverAsTheApp(): void {
		$result = $this->service()->ensureItems(
			anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1),
			definition: CasePlanEnsurerTest::migrated(),
			history: [],
			app: 'dossiq'
		);

		$this->assertSame(['intake', 'check', 'beoordeling', 'volledig', 'besluit'], $result['created']);
		$states = array_column($result['items'], 'state', 'key');
		$this->assertSame('available', $states['besluit'], 'No cascade: nothing entered besluit.');
		$this->assertSame('system:dossiq', $this->audits->findForItem(1)[0]->getActor());

		$this->expectException(CaseValidationException::class);
		$this->service()->ensureItems(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanEnsurerTest::migrated(), history: [], app: 'Not An App');
	}//end testEnsureItemsBringsAPlanOverAsTheApp()
	/**
	 * An enforcing expiry terminates the item through the one transition
	 * path, with the timer as the cause; an item already terminal, or gone,
	 * is left alone.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-item-deadlines-run-on-the-shared-clock
	 *
	 * @return void
	 */
	public function testAnExpiredTimerTerminatesItsItem(): void {
		$this->items->seed(
			[
				CaseFixtures::row(id: 1, key: 'intake', type: CaseItem::TYPE_STAGE, state: CaseItem::STATE_ACTIVE),
				CaseFixtures::row(id: 2, key: 'check', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE, parentId: 1),
				CaseFixtures::row(id: 3, key: 'done', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_COMPLETED, parentId: 1),
			]
		);

		$this->assertTrue($this->service()->onTimerExpired(itemUuid: 'item-2', timerUuid: 'timer-9'));
		$this->assertSame(CaseItem::STATE_TERMINATED, $this->items->findByUuid(uuid: 'item-2')->getState());
		$last = $this->audits->findForItem(2)[count($this->audits->findForItem(2)) - 1];
		$this->assertSame(CaseItemAudit::CAUSE_REALISATION, $last->getCause());
		$this->assertSame('flow-timer:timer-9', $last->getCauseRef());

		$this->assertFalse($this->service()->onTimerExpired(itemUuid: 'item-3', timerUuid: 'timer-9'), 'A terminal item is left alone.');
		$this->assertSame(CaseItem::STATE_COMPLETED, $this->items->findByUuid(uuid: 'item-3')->getState());
		$this->assertFalse($this->service()->onTimerExpired(itemUuid: 'item-404', timerUuid: 'timer-9'), 'A vanished item is not an error.');

		$this->items->seed([CaseFixtures::row(id: 4, key: 'late', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_ENABLED, parentId: 1)]);
		$this->assertFalse($this->service()->onTimerExpired(itemUuid: 'item-4', timerUuid: 'timer-9'), 'A term that cannot end its item is logged.');
		$this->assertSame(CaseItem::STATE_ENABLED, $this->items->findByUuid(uuid: 'item-4')->getState());
	}//end testAnExpiredTimerTerminatesItsItem()

	/**
	 * A discretionary item under a stage that has not started yet is not
	 * enableable: at creation `external-advice` waits under `assessment`,
	 * which is still available, so the enableable query lists nothing.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-caseworker-may-attach-work-no-author-drew
	 *
	 * @return void
	 */
	public function testADiscretionaryItemUnderAnIdleStageIsNotEnableable(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));

		$advice = $this->items->findByUuid('item-5');
		$this->assertSame('external-advice', $advice->getItemKey());
		$this->assertTrue($advice->getDiscretionary());
		$this->assertSame(CaseItem::STATE_AVAILABLE, $advice->getState());
		$this->assertNotSame('active', self::states($service->getPlan(objectUuid: CaseFixtures::OBJECT, uid: 'alice'))['assessment']);

		$this->assertSame([], $service->enableableItems(objectUuid: CaseFixtures::OBJECT, uid: 'alice'));
	}//end testADiscretionaryItemUnderAnIdleStageIsNotEnableable()

	/**
	 * Stored settings whose `results` is not a list (a row written before the
	 * definition was validated) constrain the end state to nothing: every
	 * result is refused, before the plan is looked at as finished or not.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-a-zaaktype-maps-to-a-case-skeleton-and-reports-what-it-could-not-map
	 *
	 * @return void
	 */
	public function testAResultSetThatIsNotAListAllowsNoResult(): void {
		$service = $this->service();
		$service->createPlan(creation: new CasePlanCreation(anchor: new CaseAnchor(objectUuid: CaseFixtures::OBJECT, registerId: 1, schemaId: 1), definition: CasePlanDefinitionTest::permitDefinition(), actor: 'alice'));
		foreach ($this->items->rows as $row) {
			$settings = $row->getPlanSettings();
			if (is_array($settings) === true && $settings !== []) {
				$settings['results'] = 'verleend';
				$row->setPlanSettings($settings);
			}
		}

		$this->writer->expects($this->never())->method('mirrorResult');
		try {
			$service->completeCase(completion: new CaseCompletion(objectUuid: CaseFixtures::OBJECT, result: 'verleend', actor: 'alice'));
			$this->fail('a scalar result set allows nothing');
		} catch (CaseValidationException $refusal) {
			$this->assertSame("Result 'verleend' is not in the case's allowed set [].", $refusal->getMessage());
		}
	}//end testAResultSetThatIsNotAListAllowsNoResult()
}//end class
