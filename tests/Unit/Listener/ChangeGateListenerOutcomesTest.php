<?php

/**
 * ChangeGateListener outcomes no other test ran.
 *
 * The hold side: a write that changes nothing, an object without a schema or
 * on a schema that does not exist, a schema whose chains are not a map, a
 * removed gated field, a caller without a session. The decision side: a
 * sequence that names no record, chain or schema, a schema that cannot be
 * read, a record without a pending change of the chain, an approval with no
 * write path wired, and a record that cannot be read when the change applies.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\TaskSequenceCompletedEvent;
use OCA\OpenRegister\Event\TaskSequenceRejectedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Listener\ChangeGateListener;
use OCA\OpenRegister\Listener\Support\ChangeGateCaller;
use OCA\OpenRegister\Listener\Support\ChangeGateDecision;
use OCA\OpenRegister\Listener\Support\ChangeGateRecords;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Early exits and failure branches of the change gate.
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Support\ChangeGateChains::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Support\ChangeGateFieldDiff::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Listener\Support\HeldChangeDecider::class)]
class ChangeGateListenerOutcomesTest extends TestCase {

	/** @var DraftVersionMapper&MockObject */
	private DraftVersionMapper $draftVersions;

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var array<int, DraftVersion> */
	private array $inserted = [];

	/** @var array<int, DraftVersion> */
	private array $deleted = [];

	/** @var array<int, DraftVersion> The drafts stored beside `sup-1`. */
	private array $existing = [];

	private ?IUser $user = null;

	protected function setUp(): void {
		$this->draftVersions = $this->createMock(DraftVersionMapper::class);
		$this->draftVersions->method('findForObject')->willReturnCallback(fn (string $objectUuid): array => ($objectUuid === 'sup-1' ? $this->existing : []));
		$this->draftVersions->method('findByKey')->willReturn(null);
		$this->draftVersions->method('insert')->willReturnCallback(
			function (DraftVersion $draft): DraftVersion {
				$this->inserted[] = $draft;
				return $draft;
			}
		);
		$this->draftVersions->method('delete')->willReturnCallback(
			function (DraftVersion $draft): DraftVersion {
				$this->deleted[] = $draft;
				return $draft;
			}
		);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->user    = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('clerk');
	}

	private function listener(?ObjectOperationsInterface $objects = null): ChangeGateListener {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->user);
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
			$this->logger,
			new ChangeGateDecision(objects: $objects)
		);
	}

	/**
	 * @param mixed $chains The schema's approval chains entry.
	 *
	 * @return Schema The schema, also answered by the mapper.
	 */
	private function schemaWith(mixed $chains): Schema {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setConfiguration(['x-openregister-approval-chains' => $chains]);
		$this->schemas->method('find')->willReturn($schema);
		return $schema;
	}

	private static function gate(array $change = ['properties' => ['iban']], ?string $onApprove = null): array {
		$chain = ['gate' => ['change' => $change], 'approvers' => [['role' => 'financieel-beheer']]];
		if ($onApprove !== null) {
			$chain['onApprove'] = $onApprove;
		}

		return ['bank-details' => $chain];
	}

	private static function supplier(array $data, ?string $schema = '12'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('sup-1');
		$object->setRegister('7');
		if ($schema !== null) {
			$object->setSchema($schema);
		}

		$object->setObject($data);
		return $object;
	}

	private function update(array $old, array $new, ?string $schema = '12'): ObjectUpdatingEvent {
		$event = new ObjectUpdatingEvent(newObject: self::supplier($new, $schema), oldObject: self::supplier($old, $schema));
		$this->listener()->handle($event);
		return $event;
	}

	private static function sequence(string $anchor = 'sup-1', string $chainKey = 'bank-details', ?int $schemaId = 12): TaskSequence {
		$sequence = new TaskSequence();
		$sequence->setAnchorObjectUuid($anchor);
		$sequence->setChainKey($chainKey);
		if ($schemaId !== null) {
			$sequence->setSchemaId($schemaId);
		}

		return $sequence;
	}

	private static function approved(TaskSequence $sequence): TaskSequenceCompletedEvent {
		return new TaskSequenceCompletedEvent(sequence: $sequence, finalTask: new Task(), decider: 'approver', statusOnApprove: 'approved');
	}

	private function pending(): DraftVersion {
		$draft = new DraftVersion();
		$draft->setObjectUuid('sup-1');
		$draft->setDraftKey('pending-1');
		$draft->setName('bank-details');
		$draft->setDelta(['iban' => 'NL02NEW']);
		$this->existing = [$draft];
		return $draft;
	}

	public function testAWriteThatChangesNothingNeverReadsTheSchema(): void {
		$this->schemas->expects($this->never())->method('find');

		$event = $this->update(['iban' => 'NL01'], ['iban' => 'NL01']);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $this->inserted);
	}

	public function testAnObjectWithoutASchemaIsNotGated(): void {
		$this->schemas->expects($this->never())->method('find');

		$event = $this->update(['iban' => 'NL01'], ['iban' => 'NL02'], schema: null);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $this->inserted);
	}

	public function testAnObjectOnASchemaThatDoesNotExistIsNotGated(): void {
		$this->schemas->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('no schema'));

		$event = $this->update(['iban' => 'NL01'], ['iban' => 'NL02']);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $this->inserted);
	}

	public function testChainsThatAreNotAMapGateNothing(): void {
		$this->schemaWith('bank-details');

		$event = $this->update(['iban' => 'NL01'], ['iban' => 'NL02']);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $this->inserted);
	}

	public function testRemovingAGatedFieldIsHeldAsAChangeToNull(): void {
		$this->schemaWith(self::gate());

		$event = $this->update(['name' => 'Acme', 'iban' => 'NL01'], ['name' => 'Acme']);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['iban' => null], $this->inserted[0]->getDelta());
	}

	public function testACallerWithoutASessionIsNeverExempt(): void {
		$this->schemaWith(self::gate(['properties' => ['iban'], 'exempt' => ['clerks']]));
		$this->user = null;

		$event = $this->update(['iban' => 'NL01'], ['iban' => 'NL02']);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(202, $event->getErrors()['status']);
		$this->assertSame('', $this->inserted[0]->getCreatedBy());
	}

	public function testASequenceWithoutRecordChainOrSchemaDecidesNothing(): void {
		$this->pending();
		// Counted, not expected never(): the lookup sits in a catch-all that would swallow the expectation failure.
		$lookups = 0;
		$this->schemas->method('find')->willReturnCallback(
			function () use (&$lookups): Schema {
				$lookups++;
				return new Schema();
			}
		);
		$listener = $this->listener();

		$listener->handle(new TaskSequenceRejectedEvent(sequence: self::sequence(anchor: ''), task: new Task()));
		$listener->handle(new TaskSequenceRejectedEvent(sequence: self::sequence(chainKey: ''), task: new Task()));
		$listener->handle(new TaskSequenceRejectedEvent(sequence: self::sequence(schemaId: null), task: new Task()));

		$this->assertSame(0, $lookups);
		$this->assertSame([], $this->deleted);
	}

	public function testASequenceWhoseSchemaCannotBeReadDecidesNothing(): void {
		$this->pending();
		$this->schemas->expects($this->once())->method('find')->willThrowException(new RuntimeException('database gone'));

		$this->listener()->handle(new TaskSequenceRejectedEvent(sequence: self::sequence(), task: new Task()));

		$this->assertSame([], $this->deleted);
	}

	public function testARecordWithoutAPendingChangeOfTheChainIsNotActedOn(): void {
		$this->pending();
		$this->schemaWith(self::gate());

		$this->listener()->handle(new TaskSequenceRejectedEvent(sequence: self::sequence(anchor: 'sup-2'), task: new Task()));

		$this->assertSame([], $this->deleted);
	}

	public function testAnApprovalWithoutAWritePathIsLoggedAndKeepsTheChange(): void {
		$this->pending();
		$this->schemaWith(self::gate(onApprove: 'applyChange'));
		$this->logger->expects($this->once())->method('warning')
			->with('[ChangeGateListener] an approved change cannot be applied: no object write path is wired.');

		$this->listener()->handle(self::approved(self::sequence()));

		$this->assertSame([], $this->deleted);
	}

	public function testARecordThatCannotBeReadAppliesThePendingDeltaAlone(): void {
		$pending = $this->pending();
		$this->schemaWith(self::gate(onApprove: 'applyChange'));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('not readable'));
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
				$saved[] = [$object, $options];
				return new ObjectEntity();
			}
		);

		$this->listener($objects)->handle(self::approved(self::sequence()));

		$this->assertCount(1, $saved);
		$this->assertSame(['iban' => 'NL02NEW'], $saved[0][0]);
		$this->assertSame('', $saved[0][1]->target->register);
		$this->assertSame('sup-1', $saved[0][1]->uuid);
		$this->assertSame([$pending], $this->deleted);
	}
}
