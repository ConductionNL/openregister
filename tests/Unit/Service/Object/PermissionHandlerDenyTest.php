<?php

/**
 * Deny wins, on the single-object verdict.
 *
 * The precedence rule has exactly one sentence — a deny removes the verb inside
 * its scope and no broader grant puts it back — and the tests here are that
 * sentence read against every grant the chain can produce: a schema rule, a
 * role, the `authenticated` pseudo-group, a per-object override and the object
 * owner.
 *
 * The LEAST-PRIVILEGED PROBE is the point of
 * `testACallerWithNoGrantIsRefusedAndTheDenyIsNotWhyItWasRefused`: a superuser
 * success proves almost nothing, so the control here is a caller who should be
 * refused with the deny absent, which separates "the deny works" from "nothing
 * works".
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Pins the deny precedence on the single-object path.
 *
 * @covers \OCA\OpenRegister\Service\Object\PermissionHandler
 * @uses   \OCA\OpenRegister\Service\Object\DenialQuestion
 * @uses \OCA\OpenRegister\Service\Object\PermissionCheck
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Kernel\Context\AnonymousEvaluationContext
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode
 * @uses \OCA\OpenRegister\Service\Rbac\DenyEntryMatcher
 * @uses \OCA\OpenRegister\Service\Rbac\DenyResolver
 * @uses \OCA\OpenRegister\Service\Rbac\GrantConstraints
 * @uses \OCA\OpenRegister\Service\Rbac\ObjectScopeResolver
 * @uses \OCA\OpenRegister\Kernel\Context\SystemOperationContext
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleEntries
 * @uses   \OCA\OpenRegister\Service\Object\GroupRuleRequest
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses   \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses   \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses   \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses   \OCA\OpenRegister\Service\Rbac\StagedDenial
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDataServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices
 * @uses \OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices
 * @uses \OCA\OpenRegister\Service\Rbac\DenyQuestion
 * @uses \OCA\OpenRegister\Service\Rbac\McpScope
 * @uses \OCA\OpenRegister\Service\Rbac\StagedDenial
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Service\Rbac\UndecidablePosture
 * @uses \OCA\OpenRegister\Service\Authorization\AuthorizationBlock
 * @uses \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate
 * @uses \OCA\OpenRegister\Service\Rbac\GrantLookup
 * @uses \OCA\OpenRegister\Service\Rbac\TokenGrantNarrower
 * @uses \OCA\OpenRegister\Service\AppPrincipalContext
 * @uses   \OCA\OpenRegister\Kernel\Contracts\AdministratorCheck
 * @uses \OCA\OpenRegister\Service\Rbac\NarrowedAuthorization
 */
class PermissionHandlerDenyTest extends TestCase {
	use AdminFollowsGroups;


	/**
	 * The match evaluator, shared so a conditional deny can be steered.
	 *
	 * @var ConditionMatcher
	 */
	private ConditionMatcher $conditionMatcher;

	/**
	 * Hands out a distinct schema id per schema built in a case.
	 *
	 * @var integer
	 */
	private int $schemaCounter = 0;

	/**
	 * Hands out a distinct uuid per object built in a case.
	 *
	 * @var integer
	 */
	private int $objectCounter = 0;

	/**
	 * Build a handler for one caller and their groups.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 * @param string[]    $groups The caller's group IDs.
	 *
	 * @return PermissionHandler The handler under test.
	 */
	private function handlerFor(?string $userId, array $groups): PermissionHandler {
		return $this->handlerInMode(userId: $userId, groups: $groups, mode: DenyEnforcementMode::MODE_ENFORCING);
	}//end handlerFor()

	/**
	 * Build a handler for one caller, in one deny enforcement mode.
	 *
	 * Every case reached through {@see handlerFor()} runs `enforcing`, because
	 * those cases test what a deny DOES and the instance default is `staging`
	 * (D15). The staging cases call this directly.
	 *
	 * @param string|null $userId The caller, or null when anonymous.
	 * @param string[]    $groups The caller's group IDs.
	 * @param string               $mode   One of DenyEnforcementMode::MODES.
	 * @param LoggerInterface|null $logger Where the staging record lands; a
	 *                                     NullLogger when the case does not read it.
	 *
	 * @return PermissionHandler The handler under test.
	 */
	private function handlerInMode(
		?string $userId,
		array $groups,
		string $mode,
		?LoggerInterface $logger = null,
	): PermissionHandler {
		$logger = ($logger ?? new NullLogger());
		$userSession = $this->createMock(IUserSession::class);
		$userManager = $this->createMock(IUserManager::class);
		$groupManager = $this->createMock(IGroupManager::class);

		$this->adminFollowsGroups(groupManager: $groupManager);
		if ($userId === null) {
			$userSession->method('getUser')->willReturn(null);
			$userManager->method('get')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
			$userSession->method('getUser')->willReturn($user);
			$userManager->method('get')->willReturn($user);
			$groupManager->method('getUserGroupIds')->willReturn($groups);
		}

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn($mode);

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->conditionMatcher,
			$appConfig,
			$logger,
			$this->createMock(ContainerInterface::class),
			null,
			null,
			null,
			new DenyResolver(new DenyEntryMatcher()),
			new DenyEnforcementMode($appConfig, $logger)
		);
	}//end handlerInMode()

	/**
	 * A schema carrying one authorization block.
	 *
	 * Each schema gets its OWN id, and each object its own uuid, because
	 * `hasPermission()` memoises a verdict per request on
	 * `(user, schema, action, owner, uuid)`. Two schemas sharing an id inside
	 * one case would have the first verdict answer for the second, and the
	 * test would be measuring the memo rather than the rule.
	 *
	 * @param array|null $authorization The block.
	 *
	 * @return Schema The schema.
	 */
	private function schemaWith(?array $authorization): Schema {
		$this->schemaCounter++;

		$schema = new Schema();
		$schema->setId($this->schemaCounter);
		$schema->setTitle('Zaak');
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schemaWith()

	/**
	 * An object carrying its own block and data.
	 *
	 * @param array|null $authorization The object's `_authorization`.
	 * @param array      $data          The object's data.
	 *
	 * @return ObjectEntity The object.
	 */
	private function objectWith(?array $authorization, array $data = []): ObjectEntity {
		$this->objectCounter++;

		$object = new ObjectEntity();
		$object->setUuid(sprintf('11111111-2222-3333-4444-%012d', $this->objectCounter));
		$object->setObject($data);
		$object->setAuthorization($authorization);

		return $object;
	}//end objectWith()

	/**
	 * Reset the shared match evaluator before every case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->conditionMatcher = $this->createMock(ConditionMatcher::class);
		$this->schemaCounter = 100;
		$this->objectCounter = 0;
	}//end setUp()

	/**
	 * The baseline: the grant this whole file then takes away.
	 *
	 * Without this passing, every refusal below could be a refusal for some
	 * other reason entirely.
	 *
	 * @return void
	 */
	public function testTheGrantWorksBeforeAnyDenyIsWritten(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith(['read' => ['behandelaars']]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
	}//end testTheGrantWorksBeforeAnyDenyIsWritten()

	/**
	 * A deny removes a verb a schema rule grants.
	 *
	 * @return void
	 */
	public function testADenyBeatsASchemaGrant(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith([
			'read' => ['behandelaars'],
			'deny' => ['read' => ['behandelaars']],
		]);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
	}//end testADenyBeatsASchemaGrant()

	/**
	 * A deny written for one of the caller's OTHER groups still reaches them.
	 *
	 * This is the scenario the spec states as "a broader grant does not restore
	 * a denied verb": the grant comes through `behandelaars`, the deny through
	 * `waarnemers`, and the caller holds both.
	 *
	 * @return void
	 */
	public function testABroaderGrantDoesNotRestoreADeniedVerb(): void {
		$handler = $this->handlerFor('ana', ['behandelaars', 'waarnemers']);
		$schema = $this->schemaWith([
			'update' => ['behandelaars'],
			'deny' => ['update' => ['waarnemers']],
		]);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'ana', objectOwner: null)));
	}//end testABroaderGrantDoesNotRestoreADeniedVerb()

	/**
	 * 🔴 A deny beats the OWNER bypass.
	 *
	 * The object-level deny an author is most likely to write is one about a
	 * row somebody owns, so an owner bypass ahead of the deny would make the
	 * feature useless in its commonest case.
	 *
	 * @return void
	 */
	public function testADenyBeatsTheOwnerBypass(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith([
			'delete' => ['behandelaars'],
			'deny' => ['delete' => ['user:ana']],
		]);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'delete'))->askedBy(userId: 'ana', objectOwner: 'ana')));
	}//end testADenyBeatsTheOwnerBypass()

	/**
	 * 🔴 An object's deny is not undone by the object replacing the schema's keys.
	 *
	 * The object's block overrides the schema's action by action. If `deny`
	 * took part in that override, an object declaring its own deny would DROP
	 * the schema's — so writing a deny would remove one.
	 *
	 * @return void
	 */
	public function testAnObjectBlockDoesNotUndoASchemaDeny(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith([
			'read' => ['behandelaars'],
			'deny' => ['read' => ['behandelaars']],
		]);
		$object = $this->objectWith(['deny' => ['update' => ['stagiairs']]]);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)->about(object: $object, register: null), _rbac: true));
	}//end testAnObjectBlockDoesNotUndoASchemaDeny()

	/**
	 * A deny written on ONE object removes the verb for that object only.
	 *
	 * This is the shape `rbac-inherits-to-children` needs from this side: the
	 * grant reaches the whole schema, and one row is taken back out of it.
	 *
	 * @return void
	 */
	public function testADenyOnOneObjectLeavesTheRestOfTheSchemaAlone(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith(['read' => ['behandelaars']]);

		$denied = $this->objectWith(['deny' => ['read' => ['behandelaars']]]);
		$other = $this->objectWith(null);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)->about(object: $denied, register: null), _rbac: true));
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)->about(object: $other, register: null), _rbac: true));
	}//end testADenyOnOneObjectLeavesTheRestOfTheSchemaAlone()

	/**
	 * A deny reaches an anonymous caller through the `public` principal.
	 *
	 * @return void
	 */
	public function testADenyReachesAnAnonymousCaller(): void {
		$handler = $this->handlerFor(null, []);
		$schema = $this->schemaWith([
			'read' => ['public'],
			'deny' => ['read' => ['public']],
		]);

		$this->assertFalse($handler->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read')));
	}//end testADenyReachesAnAnonymousCaller()

	/**
	 * 🔴 An administrator is exempt, so administration cannot be denied away.
	 *
	 * @return void
	 */
	public function testAnAdministratorIsExemptFromEveryDeny(): void {
		$handler = $this->handlerFor('root', ['admin']);
		$schema = $this->schemaWith([
			'read' => ['admin'],
			'deny' => ['read' => ['admin', 'user:root']],
		]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'root', objectOwner: null)));
	}//end testAnAdministratorIsExemptFromEveryDeny()

	/**
	 * A conditional deny bites only the rows its clause selects.
	 *
	 * @return void
	 */
	public function testAConditionalDenyBitesOnlyTheMatchingRow(): void {
		$this->conditionMatcher
			->method('objectMatchesConditions')
			->willReturnCallback(
				static function (array $object, array $match): bool {
					return (($object['status'] ?? null) === ($match['status'] ?? null));
				}
			);

		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith([
			'update' => ['behandelaars'],
			'deny' => ['update' => [['group' => 'behandelaars', 'match' => ['status' => 'gesloten']]]],
		]);

		$closed = $this->objectWith(null, ['status' => 'gesloten']);
		$open = $this->objectWith(null, ['status' => 'open']);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'ana', objectOwner: null)->about(object: $closed, register: null), _rbac: true));
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'ana', objectOwner: null)->about(object: $open, register: null), _rbac: true));
	}//end testAConditionalDenyBitesOnlyTheMatchingRow()

	/**
	 * A conditional deny with no row in hand denies nothing.
	 *
	 * A row-scoped rule asked about the schema must not answer as a blanket
	 * one.
	 *
	 * @return void
	 */
	public function testAConditionalDenyWithNoRowDeniesNothing(): void {
		$this->conditionMatcher->method('objectMatchesConditions')->willReturn(true);

		$handler = $this->handlerFor('ana', ['behandelaars']);
		$schema = $this->schemaWith([
			'update' => ['behandelaars'],
			'deny' => ['update' => [['group' => 'behandelaars', 'match' => ['status' => 'gesloten']]]],
		]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'update'))->askedBy(userId: 'ana', objectOwner: null)));
	}//end testAConditionalDenyWithNoRowDeniesNothing()

	/**
	 * The LEAST-PRIVILEGED PROBE and its control.
	 *
	 * A caller in no group named anywhere is refused with the deny present AND
	 * with it absent. That separates "the deny works" from "nothing works",
	 * which is the difference a superuser success cannot show.
	 *
	 * @return void
	 */
	public function testACallerWithNoGrantIsRefusedAndTheDenyIsNotWhyItWasRefused(): void {
		$handler = $this->handlerFor('zoe', ['gasten']);

		$withDeny = $this->schemaWith([
			'read' => ['behandelaars'],
			'deny' => ['read' => ['waarnemers']],
		]);
		$withoutDeny = $this->schemaWith(['read' => ['behandelaars']]);

		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $withDeny, action: 'read'))->askedBy(userId: 'zoe', objectOwner: null)));
		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $withoutDeny, action: 'read'))->askedBy(userId: 'zoe', objectOwner: null)));
	}//end testACallerWithNoGrantIsRefusedAndTheDenyIsNotWhyItWasRefused()

	/**
	 * An instance declaring no deny resolves exactly as it did before.
	 *
	 * @return void
	 */
	public function testAnInstanceWithNoDenyIsUnchanged(): void {
		$handler = $this->handlerFor('ana', ['behandelaars']);

		// A granted group is admitted, an ungranted one is refused, the
		// `authenticated` pseudo-group still admits, and the owner bypass still
		// bypasses. A schema with NO block at all is deliberately absent: it
		// walks the register cascade, which needs a live register mapper rather
		// than a mock, and it is covered by the existing fail-closed suite.
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['read' => ['behandelaars']]), action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
		$this->assertFalse($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['read' => ['anderen']]), action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['read' => ['authenticated']]), action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['read' => ['anderen']]), action: 'read'))->askedBy(userId: 'ana', objectOwner: 'ana')));
	}//end testAnInstanceWithNoDenyIsUnchanged()

	/**
	 * The denial is reported as a rule, not only as a refusal.
	 *
	 * This is the seam provenance rides on: the resolver already knows WHICH
	 * rule decided, and the next stage only has to say it.
	 *
	 * @return void
	 */
	public function testTheDenialNamesTheRuleThatRemovedTheVerb(): void {
		$handler = $this->handlerFor('ana', ['waarnemers']);

		$denial = $handler->denialFor(
			new DenialQuestion(authorization: ['read' => ['behandelaars'], 'deny' => ['read' => ['waarnemers']]], action: 'read'),
			'ana'
		);

		$this->assertIsArray($denial);
		$this->assertSame('waarnemers', $denial['principal']);
		$this->assertSame('read', $denial['action']);
		$this->assertSame('waarnemers', $denial['rule']);
	}//end testTheDenialNamesTheRuleThatRemovedTheVerb()

	/**
	 * Staging is the default, and in it the deny changes no answer.
	 *
	 * The same schema and the same caller as
	 * {@see testADenyBeatsASchemaGrant()}, which refuses. The only difference is
	 * the mode, which is the whole claim of D15.
	 *
	 * @return void
	 */
	public function testAStagedDenyLeavesTheGrantStanding(): void {
		$handler = $this->handlerInMode('ana', ['behandelaars'], DenyEnforcementMode::MODE_STAGING);
		$schema = $this->schemaWith([
			'read' => ['behandelaars'],
			'deny' => ['read' => ['behandelaars']],
		]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
	}//end testAStagedDenyLeavesTheGrantStanding()

	/**
	 * A staged deny is RECORDED, which is what separates a dry run from a
	 * disabled feature.
	 *
	 * The assertion is on the log rather than on the verdict, because the
	 * verdict is deliberately unchanged. A staging mode that skipped the
	 * resolution would pass the case above and fail this one, which is exactly
	 * the mistake worth catching.
	 *
	 * @return void
	 */
	public function testAStagedDenyIsRecordedWithTheRuleThatCarriesIt(): void {
		$records = [];
		$handler = $this->handlerInMode(
			'ana',
			['waarnemers'],
			DenyEnforcementMode::MODE_STAGING,
			$this->loggerRecordingWarningsInto($records)
		);
		$schema = $this->schemaWith([
			'read' => ['waarnemers'],
			'deny' => ['read' => ['waarnemers']],
		]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));

		$staged = $this->stagedRecordsIn($records);
		$this->assertCount(1, $staged);
		$this->assertSame('waarnemers', $staged[0]['context']['principal']);
		$this->assertSame('waarnemers', $staged[0]['context']['rule']);
		$this->assertSame('read', $staged[0]['context']['action']);
		$this->assertSame('ana', $staged[0]['context']['userId']);
	}//end testAStagedDenyIsRecordedWithTheRuleThatCarriesIt()

	/**
	 * `off` resolves nothing and therefore records nothing.
	 *
	 * The incident switch. An administrator reaching for it wants the deny to
	 * stop costing anything, log lines included.
	 *
	 * @return void
	 */
	public function testTheOffModeNeitherRefusesNorRecords(): void {
		$records = [];
		$handler = $this->handlerInMode(
			'ana',
			['waarnemers'],
			DenyEnforcementMode::MODE_OFF,
			$this->loggerRecordingWarningsInto($records)
		);
		$schema = $this->schemaWith([
			'read' => ['waarnemers'],
			'deny' => ['read' => ['waarnemers']],
		]);

		$this->assertTrue($handler->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))->askedBy(userId: 'ana', objectOwner: null)));
		$this->assertCount(0, $this->stagedRecordsIn($records));
	}//end testTheOffModeNeitherRefusesNorRecords()

	/**
	 * The pure resolution answers in every mode, because provenance asks it in
	 * every mode.
	 *
	 * @return void
	 */
	public function testTheDenialIsStillResolvableWhileStaging(): void {
		$handler = $this->handlerInMode('ana', ['waarnemers'], DenyEnforcementMode::MODE_STAGING);

		$denial = $handler->denialFor(
			new DenialQuestion(authorization: ['read' => ['behandelaars'], 'deny' => ['read' => ['waarnemers']]], action: 'read'),
			'ana'
		);

		$this->assertIsArray($denial);
		$this->assertSame('waarnemers', $denial['principal']);
	}//end testTheDenialIsStillResolvableWhileStaging()

	/**
	 * A remote recipient named by a deny is refused while the switch enforces.
	 *
	 * @return void
	 */
	public function testARemoteRecipientNamedByADenyIsDenied(): void {
		$handler = $this->handlerInMode(null, [], DenyEnforcementMode::MODE_ENFORCING);
		$schema = $this->schemaWith(['read' => ['public'], 'deny' => ['read' => ['waarnemers']]]);

		$denial = $handler->remoteRecipientDenial($schema, $this->objectWith(null), ['federated:bob', 'waarnemers'], 'read');

		$this->assertIsArray($denial);
		$this->assertSame('waarnemers', $denial['principal']);
		$this->assertSame('read', $denial['action']);
	}//end testARemoteRecipientNamedByADenyIsDenied()

	/**
	 * A remote recipient no deny names, and a schema without any deny, are not denied.
	 *
	 * @return void
	 */
	public function testARemoteRecipientNoDenyNamesIsNotDenied(): void {
		$handler = $this->handlerInMode(null, [], DenyEnforcementMode::MODE_ENFORCING);

		$this->assertNull(
			$handler->remoteRecipientDenial(
				$this->schemaWith(['read' => ['public'], 'deny' => ['read' => ['waarnemers']]]),
				$this->objectWith(null),
				['federated:bob'],
				'read'
			)
		);
		$this->assertNull($handler->remoteRecipientDenial($this->schemaWith(['read' => ['public']]), $this->objectWith(null), ['waarnemers'], 'read'));
	}//end testARemoteRecipientNoDenyNamesIsNotDenied()

	/**
	 * Staging records a remote recipient's denial under its last principal and admits it; `off` does neither.
	 *
	 * @return void
	 */
	public function testARemoteRecipientsStagedDenyIsRecordedAndAdmitted(): void {
		$records = [];
		$handler = $this->handlerInMode(null, [], DenyEnforcementMode::MODE_STAGING, $this->loggerRecordingWarningsInto($records));
		$schema = $this->schemaWith(['read' => ['public'], 'deny' => ['read' => ['waarnemers']]]);

		$this->assertNull($handler->remoteRecipientDenial($schema, $this->objectWith(null), ['waarnemers', 'federated:bob'], 'read'));

		$staged = $this->stagedRecordsIn($records);
		$this->assertCount(1, $staged);
		$this->assertSame('federated:bob', $staged[0]['context']['userId']);
		$this->assertSame('read', $staged[0]['context']['action']);
		$this->assertSame('waarnemers', $staged[0]['context']['principal']);

		$records = [];
		$off = $this->handlerInMode(null, [], DenyEnforcementMode::MODE_OFF, $this->loggerRecordingWarningsInto($records));
		$this->assertNull($off->remoteRecipientDenial($schema, $this->objectWith(null), ['waarnemers'], 'read'));
		$this->assertCount(0, $this->stagedRecordsIn($records));
	}//end testARemoteRecipientsStagedDenyIsRecordedAndAdmitted()

	/**
	 * A schema the handler cannot resolve answers the unresolvable denial, naming the first principal.
	 *
	 * @return void
	 */
	public function testARemoteRecipientOfAnUnknownSchemaKindIsUnresolvable(): void {
		$handler = $this->handlerInMode(null, [], DenyEnforcementMode::MODE_ENFORCING);

		$this->assertSame(
			['rule' => null, 'principal' => 'federated:bob', 'action' => 'read', 'conditional' => false, 'unresolvable' => true],
			$handler->remoteRecipientDenial($this->createMock(SchemaInterface::class), $this->objectWith(null), ['federated:bob'], 'read')
		);
	}//end testARemoteRecipientOfAnUnknownSchemaKindIsUnresolvable()

	/**
	 * A logger that keeps every warning it is handed.
	 *
	 * The staging record IS the feature, so the assertion has to read the log
	 * rather than the verdict: in staging the verdict is deliberately the same
	 * one an instance with no deny at all would give.
	 *
	 * @param array<int, array{message: string, context: array}> $records Filled by reference.
	 *
	 * @return LoggerInterface The capturing logger.
	 */
	private function loggerRecordingWarningsInto(array &$records): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []) use (&$records): void {
				$records[] = ['message' => (string)$message, 'context' => $context];
			}
		);

		return $logger;
	}//end loggerRecordingWarningsInto()

	/**
	 * A logger capturing the info lines, where the refusals are recorded.
	 *
	 * @param array<int, array{message: string, context: array}> $records Filled with every info line.
	 *
	 * @return LoggerInterface The recorder.
	 */
	private function loggerRecordingInfoInto(array &$records): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string|\Stringable $message, array $context = []) use (&$records): void {
				$records[] = ['message' => (string)$message, 'context' => $context];
			}
		);

		return $logger;
	}//end loggerRecordingInfoInto()

	/**
	 * 🔴 A refusal names the rule that produced it, not only the verdict.
	 *
	 * Task 3.3. A denial log carrying the verdict alone tells an administrator
	 * that somebody was refused and leaves them to guess which of four levels
	 * did it. The rule for the verb is the thing they open, so the rule is what
	 * the line carries.
	 *
	 * @return void
	 */
	public function testARefusalWithoutADenyStillNamesTheRuleThatDecidedIt(): void {
		$records = [];
		$handler = $this->handlerInMode(
			'ana',
			['gasten'],
			DenyEnforcementMode::MODE_ENFORCING,
			$this->loggerRecordingInfoInto($records)
		);

		$this->assertFalse(
			$handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['update' => ['behandelaars']]), action: 'update'))->askedBy(userId: 'ana', objectOwner: null))
		);

		$refusals = array_values(
			array_filter(
				$records,
				static fn (array $record): bool => str_contains($record['message'], 'Action refused')
			)
		);

		$this->assertCount(1, $refusals);
		$this->assertSame(['behandelaars'], $refusals[0]['context']['rule']);
		$this->assertSame('update', $refusals[0]['context']['action']);
		$this->assertSame('ana', $refusals[0]['context']['userId']);
		$this->assertSame(['gasten'], $refusals[0]['context']['principals']);
		$this->assertStringContainsString('does not name this caller', $refusals[0]['context']['reason']);
	}//end testARefusalWithoutADenyStillNamesTheRuleThatDecidedIt()

	/**
	 * A verb no block mentions is refused for a different reason, and says so.
	 *
	 * "Nobody granted you this" and "the rule for this verb does not list you"
	 * send an administrator to two different screens, so the line separates
	 * them rather than reporting one refusal twice.
	 *
	 * @return void
	 */
	public function testARefusalSaysWhenNoRuleNamesTheVerbAtAll(): void {
		$records = [];
		$handler = $this->handlerInMode(
			'ana',
			['gasten'],
			DenyEnforcementMode::MODE_ENFORCING,
			$this->loggerRecordingInfoInto($records)
		);

		$this->assertFalse(
			$handler->hasPermission(ask: (new PermissionAsk(schema: $this->schemaWith(['read' => ['behandelaars']]), action: 'update'))->askedBy(userId: 'ana', objectOwner: null))
		);

		$refusals = array_values(
			array_filter(
				$records,
				static fn (array $record): bool => str_contains($record['message'], 'Action refused')
			)
		);

		$this->assertCount(1, $refusals);
		$this->assertNull($refusals[0]['context']['rule']);
		$this->assertStringContainsString('names this verb', $refusals[0]['context']['reason']);
	}//end testARefusalSaysWhenNoRuleNamesTheVerbAtAll()

	/**
	 * The staged-denial lines among everything else the handler logged.
	 *
	 * @param array<int, array{message: string, context: array}> $records Every captured warning.
	 *
	 * @return array<int, array{message: string, context: array}> Only the staged denials.
	 */
	private function stagedRecordsIn(array $records): array {
		return array_values(
			array_filter(
				$records,
				static fn (array $record): bool => str_contains($record['message'], 'would refuse this action')
			)
		);
	}//end stagedRecordsIn()
}//end class
