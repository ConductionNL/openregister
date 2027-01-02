<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A bulk save refuses a locked, archived or frozen stored row, as a single save does.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Object\BulkRowChecks;
use OCA\OpenRegister\Service\Object\BulkRowRules;
use OCA\OpenRegister\Service\Object\BulkWriteGuards;
use OCA\OpenRegister\Service\Object\BulkSaveReporting;
use OCA\OpenRegister\Service\Object\BulkSaveSession;
use OCA\OpenRegister\Service\Object\BulkSaveStores;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SafeguardBatchRun;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use OCA\OpenRegister\Service\Flow\FlowRunFrame;
use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;

/**
 * Caller `alice` sends one row naming a stored row in a given state. The permission handler
 * admits or refuses as the test says; the row's state decides the rest.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObjects::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\BulkRowRules::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\BulkSafeguardRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Exception\LockedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectStateWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectStateMarker::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkRowChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DottedParamTree::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SafeguardBatchRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SafeguardRejection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryParts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchScopeFilters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MaskedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\SearchPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectLocking::class)]
class SaveObjectsStoredStateGuardTest extends TestCase {

	private const UUID = '11111111-1111-4111-8111-111111111111';

	private const RUN = '22222222-2222-4222-8222-222222222222';

	private const BOB_LOCK = ['kind' => ObjectEntity::LOCK_KIND_USER, 'user' => 'bob'];

	private const ALICE_LOCK = ['kind' => ObjectEntity::LOCK_KIND_USER, 'user' => 'alice'];

	private const RUN_LOCK = ['kind' => ObjectEntity::LOCK_KIND_RUN, 'runUuid' => self::RUN, 'user' => 'bob'];

	private const STATE = ['by' => 'bob', 'at' => '2026-01-01T00:00:00+00:00', 'reason' => 'kept'];

	/**
	 * The stored row the batch names.
	 */
	private ObjectEntity $stored;

	/**
	 * What the batch lookup finds, by uuid.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $prefetched;

	/**
	 * Whether the permission handler grants the row's action.
	 */
	private bool $granted = true;

	/**
	 * The flow-run stack the write happens under.
	 */
	private FlowRunContext $flow;

	/**
	 * A run context other than the flow engine's stack, when a test sets one.
	 *
	 * @var CurrentFlowRunInterface|null
	 */
	private ?CurrentFlowRunInterface $runContext = null;

	protected function setUp(): void {
		$this->flow = new FlowRunContext();
		$this->stored = new ObjectEntity();
		$this->stored->setUuid(self::UUID);
		$this->stored->setOwner('bob');
		$this->stored->setOrganisation('org-a');
		$this->stored->setObject(['title' => 'stored']);
		$this->prefetched = [self::UUID => $this->stored];
	}//end setUp()

	/**
	 * Screen one row and answer its refusal, or null when it passes.
	 *
	 * @param array $flags The rbac and multitenancy flags sent.
	 *
	 * @return string|null
	 */
	private function screen(array $flags = ['rbac' => true, 'multitenancy' => true]): ?string {
		$schema = new Schema();
		$schema->setId(681);
		$schema->setSlug('planned');
		$register = new Register();
		$register->setId(10);

		$result = ['invalid' => [], 'statistics' => ['invalid' => 0, 'errors' => 0]];
		$rows = [['id' => self::UUID, 'title' => 'overwritten']];
		$batch = new SafeguardBatchRun(objects: $rows, defaults: new BulkBatchDefaults($register, $schema), flags: $flags + ['validation' => false], result: $result);
		$passed = (new ReflectionMethod(SaveObjects::class, 'applyBulkSafeguards'))->invokeArgs($this->handler(), [$batch]);
		$result = $batch->result;
		if ($passed !== []) {
			return null;
		}

		return $result['invalid'][0]['error'];
	}//end screen()

	/**
	 * The bulk save handler over a mapper that finds the stored row.
	 *
	 * @return SaveObjects
	 */
	private function handler(): SaveObjects {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('findObjectsByUuidsInRegisterSchema')->willReturnCallback(fn (): array => $this->prefetched);
		$mapper->method('callerOrganisationsHold')->willReturn(true);
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturnCallback(PermissionAskArgs::spread(fn (): bool => $this->granted));

		return new SaveObjects(
			stores: new BulkSaveStores(catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $mapper), saveHandler: $this->createMock(SaveObject::class)),
			session: new BulkSaveSession(userSession: $session, organisationService: $this->createMock(OrganisationService::class), groupManager: $this->createMock(IGroupManager::class)),
			reporting: new BulkSaveReporting(logger: new NullLogger()),
			checks: new BulkRowChecks(permissionHandler: $permissions, rowRules: new BulkRowRules(guards: new BulkWriteGuards(runContext: $this->runContext ?? $this->flow)))
		);
	}//end handler()

	public function testARowLockedByAnotherUserIsRefused(): void {
		$this->stored->setLocked(self::BOB_LOCK);

		$this->assertSame(
			'Cannot update object: Object is locked by bob. Please unlock the object before attempting to update it.',
			$this->screen()
		);
	}

	public function testALockHoldsWithRbacSwitchedOff(): void {
		$this->stored->setLocked(self::BOB_LOCK);

		$this->assertStringContainsString(
			'locked by bob',
			(string)$this->screen(flags: ['rbac' => false, 'multitenancy' => false])
		);
	}

	public function testTheLockHolderPasses(): void {
		$this->stored->setLocked(self::ALICE_LOCK);

		$this->assertNull($this->screen());
	}

	public function testTheRunHoldingALockPasses(): void {
		$this->stored->setLocked(self::RUN_LOCK);
		$this->flow->push(frame: new FlowRunFrame(runUuid: self::RUN, nodeId: 'write', sequence: 1));

		$this->assertNull($this->screen());
	}

	/**
	 * The bulk rules need only the Core port that names the writing run, not the flow engine's stack.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-areas-reference-only-lower-areas
	 */
	public function testAnyCurrentRunPortAdmitsTheRunHoldingALock(): void {
		$this->stored->setLocked(self::RUN_LOCK);
		$this->runContext = new class(self::RUN) implements CurrentFlowRunInterface {
			public function __construct(private readonly string $run) {
			}

			public function currentRunUuid(): ?string {
				return $this->run;
			}
		};

		$this->assertNull($this->screen());
	}//end testAnyCurrentRunPortAdmitsTheRunHoldingALock()

	public function testARunLockRefusesAPerson(): void {
		$this->stored->setLocked(self::RUN_LOCK);

		$this->assertStringContainsString('Object is locked by', (string)$this->screen());
	}

	public function testALockIsNotAnnouncedToACallerWithoutTheUpdateRight(): void {
		$this->stored->setLocked(self::BOB_LOCK);
		$this->granted = false;

		$this->assertSame(
			'Permission denied for action update on schema planned',
			$this->screen()
		);
	}

	public function testAnArchivedRowIsRefused(): void {
		$this->stored->setArchived(self::STATE);

		$this->assertStringContainsString(
			'Cannot write to this object: it was archived by',
			(string)$this->screen()
		);
	}

	public function testAFrozenRowIsRefused(): void {
		$this->stored->setFrozen(self::STATE);

		$this->assertStringContainsString(
			'Cannot write to this object: it was frozen by',
			(string)$this->screen()
		);
	}

	public function testAnOrdinaryStoredRowPasses(): void {
		$this->assertNull($this->screen());
	}

	public function testACreateIsNotAskedAboutState(): void {
		$this->stored->setLocked(self::BOB_LOCK);
		$this->prefetched = [];

		$this->assertNull($this->screen());
	}
}//end class
