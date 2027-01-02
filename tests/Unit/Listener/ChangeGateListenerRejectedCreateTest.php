<?php

/**
 * A rejected submission on a create gate is never stored (approval-workflow).
 *
 * Drives the real ChangeGateListener, DraftService and DraftFinder over an
 * in-memory draft table: a create on a schema with a change gate on `create`
 * is held as a pending change under its reserved uuid, and the rejection of
 * the chain's sequence discards it without ever calling the object write path.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/approval-workflow/spec.md#scenario-a-rejected-submission-is-never-stored
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\ChangeGateListener;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateWrites;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Listener\Support\HeldChangeAudit;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ChangeGateListenerRejectedCreateTest extends TestCase {

	/**
	 * The draft table: every pending change written, until it is deleted.
	 *
	 * @var list<DraftVersion>
	 */
	private array $drafts = [];

	/**
	 * Every write that reached the object write path.
	 *
	 * @var list<mixed>
	 */
	private array $saved = [];

	/**
	 * The audit trail entries written, in order.
	 *
	 * @var list<AuditedChange>
	 */
	private array $audited = [];

	private ChangeGateListener $listener;

	protected function setUp(): void {
		$rows = $this->createMock(DraftVersionMapper::class);
		$rows->method('findForObject')->willReturnCallback(
			fn (string $objectUuid): array => array_values(array_filter($this->drafts, static fn (DraftVersion $d): bool => $d->getObjectUuid() === $objectUuid))
		);
		$rows->method('findByKey')->willReturn(null);
		$rows->method('insert')->willReturnCallback(function (DraftVersion $draft): DraftVersion {
			$this->drafts[] = $draft;
			return $draft;
		});
		$rows->method('delete')->willReturnCallback(function (DraftVersion $draft): DraftVersion {
			$this->drafts = array_values(array_filter($this->drafts, static fn (DraftVersion $d): bool => $d !== $draft));
			return $draft;
		});

		$schema = new Schema();
		$schema->setId(12);
		$schema->setConfiguration(['x-openregister-approval-chains' => [
			'intake' => ['gate' => ['change' => ['properties' => [], 'on' => ['create']]], 'approvers' => [['role' => 'subsidie-beoordelaar']], 'onApprove' => 'applyChange'],
		]]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->method('saveObject')->willReturnCallback(function (mixed $object): ObjectEntity {
			$this->saved[] = $object;
			return new ObjectEntity();
		});

		$trail = $this->createMock(AuditTrailMapperInterface::class);
		$trail->method('recordChange')->willReturnCallback(function (AuditedChange $change): \OCA\OpenRegister\Db\AuditTrail {
			$this->audited[] = $change;
			return new \OCA\OpenRegister\Db\AuditTrail();
		});

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('applicant');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);

		$this->listener = new ChangeGateListener(
			new ChangeGateRecords(
				$schemas,
				new DraftFinder(
					objects: $this->createMock(ObjectOperationsInterface::class),
					versions: new DraftService($rows, $this->createMock(PermissionCheckInterface::class)),
					versionRows: $rows
				)
			),
			new ChangeGateCaller($session, $groups),
			$this->createMock(LoggerInterface::class),
			new ChangeGateDecision(writes: new ChangeGateWrites(objects: $objects, audit: new HeldChangeAudit($trail, $this->createMock(LoggerInterface::class))))
		);
	}

	private function aanvraag(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('aanvraag-1');
		$object->setRegister('7');
		$object->setSchema('12');
		$object->setObject(['titel' => 'Groene daken', 'bedrag' => 25000]);
		return $object;
	}

	private function rejection(): TaskSequenceRejectedEvent {
		$sequence = new TaskSequence();
		$sequence->setAnchorObjectUuid('aanvraag-1');
		$sequence->setSchemaId(12);
		$sequence->setChainKey('intake');

		$task = new Task();
		$task->setCompletedBy('reviewer');
		$task->setComment('The applicant is not eligible');
		return new TaskSequenceRejectedEvent(sequence: $sequence, task: $task);
	}

	public function testARejectedSubmissionOnACreateGateIsNeverStored(): void {
		$submitted = new ObjectCreatingEvent(object: $this->aanvraag());

		$this->listener->handle($submitted);

		// The submission is held, not written: a 202 and one pending change under the reserved uuid.
		$this->assertTrue($submitted->isPropagationStopped());
		$this->assertSame(202, $submitted->getErrors()['status']);
		$this->assertCount(1, $this->drafts);
		$this->assertSame('aanvraag-1', $this->drafts[0]->getObjectUuid());

		$this->listener->handle($this->rejection());

		$this->assertSame([], $this->drafts, 'the rejected pending change is discarded');
		$this->assertSame([], $this->saved, 'no aanvraag object is ever written under that uuid');
	}

	/**
	 * The trail of the record shows the submission, the rejection and the reason.
	 *
	 * @return void
	 */
	public function testTheAuditTrailRecordsTheSubmissionTheRejectionAndItsReason(): void {
		$this->listener->handle(new ObjectCreatingEvent(object: $this->aanvraag()));
		$this->listener->handle($this->rejection());

		$this->assertCount(2, $this->audited);
		[$held, $rejected] = $this->audited;

		$this->assertSame('held', $held->action);
		$this->assertArrayNotHasKey('titel', $held->new->getObject(), 'the held entry carries the record identity only, never its fields');
		$this->assertSame('aanvraag-1', $held->new->getUuid());
		$this->assertSame('applicant', $held->details->marks['submittedBy']);
		$this->assertSame('intake', $held->details->marks['chain']);

		$this->assertSame('rejected', $rejected->action);
		$this->assertSame('aanvraag-1', $rejected->new->getUuid());
		$this->assertSame('reviewer', $rejected->details->marks['rejectedBy']);
		$this->assertSame('The applicant is not eligible', $rejected->details->marks['reason']);
		$this->assertSame($held->details->marks['pendingChange'], $rejected->details->marks['pendingChange']);
	}
}
