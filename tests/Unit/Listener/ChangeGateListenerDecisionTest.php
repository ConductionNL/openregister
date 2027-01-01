<?php

/**
 * ChangeGateListener — a held change starts its chain's decision, which the submitter may not take.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Db\TaskSequenceMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Exception\TaskSeparationOfDutiesException;
use OCA\OpenRegister\Listener\ChangeGateListener;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Task\ResolvedChain;
use OCA\OpenRegister\Service\Task\SequenceAnchor;
use OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard;
use OCA\OpenRegister\Service\Task\TaskSequenceServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Changing a supplier's IBAN as `clerk` holds the change and opens the
 * `bank-details` sequence with `clerk` as its requester; `clerk`'s own
 * decision on it is refused for separation of duties.
 *
 *
 * @spec openspec/specs/approval-workflow/spec.md
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Support\HeldChange::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ChangeGateListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\ApprovalChainSequences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\ChangeGateDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\ResolvedChain::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\SequenceAnchor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSequenceDecisionGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Task::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskSequence::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectCreatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Exception\TaskSeparationOfDutiesException::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftFinder::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\ChangeGateCaller::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\ChangeGateDecision::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\ChangeGateRecords::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\GatedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NewDraft::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DraftLiveData::class)]
class ChangeGateListenerDecisionTest extends TestCase {

	/**
	 * How often the gate reads the schema before the chain is compiled.
	 *
	 * @var int
	 */
	private const GATE_SCHEMA_READS = 1;

	/** @var DraftVersionMapper&MockObject */
	private DraftVersionMapper $draftVersions;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var ApprovalChainAnnotationInstaller&MockObject */
	private ApprovalChainAnnotationInstaller $installer;

	/** @var TaskSequenceServiceInterface&MockObject */
	private TaskSequenceServiceInterface $sequenceService;

	/** @var array<int, DraftVersion> */
	private array $inserted = [];

	/** @var array<int, array{chain: ResolvedChain, anchor: SequenceAnchor}> */
	private array $provisioned = [];

	protected function setUp(): void {
		$this->draftVersions = $this->createMock(DraftVersionMapper::class);
		$this->draftVersions->method('findForObject')->willReturn([]);
		$this->draftVersions->method('findByKey')->willReturn(null);
		$this->draftVersions->method('insert')->willReturnCallback(function (DraftVersion $draft): DraftVersion {
			$this->inserted[] = $draft;
			return $draft;
		});

		$schema = new Schema();
		$schema->setId(12);
		$schema->setConfiguration(['x-openregister-approval-chains' => [
			'bank-details' => ['gate' => ['change' => ['properties' => ['iban']]], 'approvers' => [['role' => 'financieel-beheer']]],
		]]);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('find')->willReturn($schema);

		$this->installer = $this->createMock(ApprovalChainAnnotationInstaller::class);
		$this->sequenceService = $this->createMock(TaskSequenceServiceInterface::class);
		$this->sequenceService->method('chain')->willReturnCallback(fn (array $template, ?array $tierPositions = null): ResolvedChain => new ResolvedChain(template: $template, tierPositions: $tierPositions));
		$this->sequenceService->method('anchorOf')->willReturnCallback(fn (string $objectUuid, ?string $requesterId): SequenceAnchor => new SequenceAnchor(objectUuid: $objectUuid, requesterId: $requesterId));
		$this->sequenceService->method('provision')->willReturnCallback(function (ResolvedChain $chain, SequenceAnchor $anchor): TaskSequence {
			$this->provisioned[] = ['chain' => $chain, 'anchor' => $anchor];
			return new TaskSequence();
		});
	}

	private function listener(?string $uid = 'clerk'): ChangeGateListener {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['clerks']);

		return new ChangeGateListener(
			new ChangeGateRecords(
				$this->schemas,
				new DraftFinder(
					objects: $this->createMock(ObjectOperationsInterface::class),
					versions: new DraftService($this->draftVersions, $this->createMock(PermissionCheckInterface::class)),
					versionRows: $this->draftVersions
				)
			),
			new ChangeGateCaller($session, $groups),
			$this->createMock(LoggerInterface::class),
			new ChangeGateDecision(
				sequences: new ApprovalChainSequences(
					sequenceMapper: $this->createMock(TaskSequenceMapperInterface::class),
					sequenceService: $this->sequenceService,
					installer: $this->installer
				)
			)
		);
	}

	private function supplier(array $data, string $uuid = 'sup-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema('12');
		$object->setObject($data);
		return $object;
	}

	public function testAHeldChangeStartsTheChainsSequenceWithTheSubmitterAsRequester(): void {
		$template = ['templateId' => 'schema-12-bank-details', 'positions' => [['role' => 'financieel-beheer']]];
		$this->installer->expects($this->once())->method('compile')
			->with($this->isInstanceOf(Schema::class), 'bank-details')
			->willReturn($template);
		$event = new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL02NEW']), oldObject: $this->supplier(['iban' => 'NL01OLD']));

		$this->listener()->handle($event);

		$this->assertSame(202, $event->getErrors()['status']);
		$this->assertCount(1, $this->inserted);
		$this->assertCount(1, $this->provisioned);
		$this->assertSame($template, $this->provisioned[0]['chain']->template);
		$this->assertSame('sup-1', $this->provisioned[0]['anchor']->objectUuid);
		$this->assertSame('clerk', $this->provisioned[0]['anchor']->requesterId);
		$this->assertSame(7, $this->provisioned[0]['anchor']->registerId);
	}

	public function testAHeldChangeWithoutASignedInSubmitterStartsTheSequenceWithoutARequester(): void {
		$this->installer->method('compile')->willReturn(['templateId' => 't', 'positions' => [['role' => 'r']]]);
		$event = new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL02NEW']), oldObject: $this->supplier(['iban' => 'NL01OLD']));

		$this->listener(uid: null)->handle($event);

		$this->assertSame(202, $event->getErrors()['status']);
		$this->assertCount(1, $this->provisioned);
		$this->assertNull($this->provisioned[0]['anchor']->requesterId);
		$this->assertSame('sup-1', $this->provisioned[0]['anchor']->objectUuid);
	}

	public function testARecordWhoseRegisterIsNoIdAnchorsItsSequenceWithoutARegister(): void {
		$this->installer->method('compile')->willReturn(['templateId' => 't', 'positions' => [['role' => 'r']]]);
		$new = $this->supplier(['iban' => 'NL02NEW']);
		$new->setRegister('leveranciers');
		$old = $this->supplier(['iban' => 'NL01OLD']);
		$old->setRegister('leveranciers');
		$event = new ObjectUpdatingEvent(newObject: $new, oldObject: $old);

		$this->listener()->handle($event);

		$this->assertCount(1, $this->provisioned);
		$this->assertNull($this->provisioned[0]['anchor']->registerId);
	}

	public function testAHeldCreateAnchorsTheSequenceOnTheReservedUuid(): void {
		$this->installer->method('compile')->willReturn(['templateId' => 't', 'positions' => [['role' => 'r']]]);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$schema = new Schema();
		$schema->setId(12);
		$schema->setConfiguration(['x-openregister-approval-chains' => [
			'new-supplier' => ['gate' => ['change' => ['properties' => [], 'on' => ['create']]], 'approvers' => [['role' => 'r']]],
		]]);
		$this->schemas->method('find')->willReturn($schema);
		$event = new ObjectCreatingEvent(object: $this->supplier(['name' => 'Acme'], 'new-1'));

		$this->listener()->handle($event);

		$this->assertSame(202, $event->getErrors()['status']);
		$this->assertSame('new-1', $this->provisioned[0]['anchor']->objectUuid);
	}

	public function testAChainThatCannotStartItsDecisionHoldsNothingAndRefuses(): void {
		$this->installer->method('compile')->willReturn(null);
		$event = new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL02NEW']), oldObject: $this->supplier(['iban' => 'NL01OLD']));

		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(ChangeGateListener::CODE_MISCONFIGURED, $event->getErrors()['code']);
		$this->assertSame([], $this->inserted, 'no pending change waits for a decision nobody can take');
		$this->assertSame([], $this->provisioned);
	}

	public function testASchemaGoneBeforeItsChainCompilesHoldsNothingAndRefuses(): void {
		// The gate read the schema and found the chain; by the time the chain is
		// compiled the schema no longer resolves (deleted in between). That is
		// refused as a misconfigured chain, like one that does not compile.
		$schema = $this->schemas->find(id: '12');
		$reads  = 0;
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schemas->method('find')->willReturnCallback(
			static function () use ($schema, &$reads): Schema {
				$reads++;
				if ($reads > self::GATE_SCHEMA_READS) {
					throw new DoesNotExistException('Schema 12 was deleted');
				}

				return $schema;
			}
		);
		$this->installer->expects($this->never())->method('compile');
		$event = new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL02NEW']), oldObject: $this->supplier(['iban' => 'NL01OLD']));

		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(ChangeGateListener::CODE_MISCONFIGURED, $event->getErrors()['code']);
		$this->assertSame([], $this->inserted, 'no pending change waits for a decision nobody can take');
		$this->assertSame([], $this->provisioned);
	}

	public function testAnUngatedChangeStartsNothing(): void {
		$this->installer->expects($this->never())->method('compile');
		$event = new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL01', 'phone' => '020']), oldObject: $this->supplier(['iban' => 'NL01', 'phone' => '010']));

		$this->listener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $this->provisioned);
	}

	/**
	 * The clerk who submitted a held change may not decide it; a colleague may.
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#scenario-a-clerk-tries-to-approve-their-own-bank-account-change
	 *
	 * @return void
	 */
	public function testTheSubmittersOwnDecisionIsRefusedForSeparationOfDuties(): void {
		$this->installer->method('compile')->willReturn(['templateId' => 't', 'positions' => [['role' => 'financieel-beheer']]]);
		$this->listener()->handle(new ObjectUpdatingEvent(newObject: $this->supplier(['iban' => 'NL02']), oldObject: $this->supplier(['iban' => 'NL01'])));

		// The sequence as provisioned for the held change: its requester is the submitter.
		$sequence = new TaskSequence();
		$sequence->setUuid('seq-1');
		$sequence->setRequesterId($this->provisioned[0]['anchor']->requesterId);
		$sequenceMapper = $this->createMock(TaskSequenceMapperInterface::class);
		$sequenceMapper->method('findByUuid')->willReturn($sequence);
		$task = new Task();
		$task->setSequenceUuid('seq-1');
		$guard = new TaskSequenceDecisionGuard($sequenceMapper);

		$guard->assertDecidable(task: $task, actor: 'approver');

		$this->expectException(TaskSeparationOfDutiesException::class);
		$this->expectExceptionMessage("Separation of duties: 'clerk' requested this approval and may not decide it.");
		$guard->assertDecidable(task: $task, actor: 'clerk');
	}
}
