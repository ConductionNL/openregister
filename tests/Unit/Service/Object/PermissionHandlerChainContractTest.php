<?php

/**
 * OpenRegister - what the RBAC rule chain hands to its collaborators.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rbac-zaaktype/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Error;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\DerivedGrantResolver;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use RuntimeException;
use Stringable;

/**
 * Pins what evaluatePermission() passes on: the envelope a conditional rule is
 * matched against, the payload of the custom-verb event, the caller id the
 * private scope and the deny pass see, unusual group lists, and which
 * exceptions escape.
 *
 * Every call to a collaborator is recorded in order in `$trace`.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\CustomScopeEvaluatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\CustomScopeEvaluatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesTrait(\OCA\OpenRegister\Event\CustomScopeAccessors::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionsDeclaringEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ActionElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ElevatedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StagedDenial::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesTrait(\OCA\OpenRegister\Event\EvaluatedSchemaActionAccessors::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\AppPrincipalContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class PermissionHandlerChainContractTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private const REFUSED = 'info: [PermissionHandler] Action refused; the rule that decided it is named below ';

	/**
	 * The collaborator calls of the current case, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $trace = [];

	/**
	 * The log lines of the current case, without file and line.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * Conditional rules, one per way a caller reaches a group: what the matcher receives.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: list<array<string, mixed>>}>
	 */
	public static function conditionalRules(): array {
		$match    = ['organisation' => 'org-1'];
		$object   = ['owner' => 'bea', 'organisation' => 'org-1', 'data' => ['title' => 't', '@self' => ['x' => 1]]];
		$envelope = ['id' => self::UUID, 'title' => 't', '@self' => self::recordSelf()];
		$ana      = ['id' => 'ana', 'groups' => ['behandelaars']];
		$matched  = [['cond' => [$envelope, $match]]];

		return [
			'a group'                         => [
				['auth' => ['read' => [['group' => 'behandelaars', 'match' => $match]]], 'user' => $ana, 'object' => $object],
				true,
				[['userManager.get' => 'ana'], ...$matched],
			],
			'the record organisation wins over an @self.organisation in its data' => [
				[
					'auth'   => ['read' => [['group' => 'behandelaars', 'match' => $match]]],
					'user'   => $ana,
					'object' => ['owner' => 'bea', 'organisation' => 'org-1', 'data' => ['title' => 't', '@self' => ['organisation' => 'own']]],
				],
				true,
				[['userManager.get' => 'ana'], ['cond' => [['id' => self::UUID, 'title' => 't', '@self' => self::recordSelf()], $match]]],
			],
			'public for an anonymous reader'  => [
				['auth' => ['read' => [['group' => 'public', 'match' => $match]]], 'user' => null, 'object' => $object],
				true,
				$matched,
			],
			'public for an anonymous create'  => [
				['auth' => ['create' => [['group' => 'public', 'match' => $match]]], 'user' => null, 'object' => $object, 'action' => 'create'],
				true,
				$matched,
			],
			'public for an unknown user id'   => [
				['auth' => ['read' => [['group' => 'public', 'match' => $match]]], 'user' => 'ghost', 'object' => $object],
				true,
				[['userManager.get' => 'ghost'], ...$matched],
			],
			'authenticated without groups'    => [
				['auth' => ['read' => [['group' => 'authenticated', 'match' => $match]]], 'user' => ['id' => 'cas', 'groups' => []], 'object' => $object],
				true,
				[['userManager.get' => 'cas'], ...$matched],
			],
			'a user override'                 => [
				['auth' => ['read' => [['user' => 'ana', 'match' => $match]]], 'user' => ['id' => 'ana', 'groups' => []], 'object' => $object],
				true,
				[['userManager.get' => 'ana'], ...$matched],
			],
			'public inherited by a user'      => [
				['auth' => ['read' => [['group' => 'public', 'match' => $match]]], 'user' => $ana, 'object' => $object],
				true,
				[['userManager.get' => 'ana'], ...$matched],
			],
		];
	}//end conditionalRules()

	/**
	 * The `@self` the matcher reads for the cases' record: the record's metadata, owner `bea` in `org-1`.
	 *
	 * @return array<string, mixed>
	 */
	private static function recordSelf(): array {
		$record = new ObjectEntity();
		$record->setUuid(self::UUID);
		$record->setOrganisation('org-1');
		$record->setOwner('bea');
		$self = $record->getMatchEnvelope()['@self'];
		self::assertSame(['id' => self::UUID, 'owner' => 'bea', 'organisation' => 'org-1'], array_intersect_key($self, ['id' => 0, 'owner' => 0, 'organisation' => 0]));
		self::assertArrayNotHasKey('x', $self);

		return $self;
	}//end recordSelf()

	/**
	 * A conditional rule is matched against the object data with @self taken from the record's metadata.
	 *
	 * @param array<string, mixed>       $case    The case
	 * @param bool                       $verdict The expected verdict
	 * @param list<array<string, mixed>> $trace   The expected collaborator calls
	 *
	 * @return void
	 */
	#[DataProvider('conditionalRules')]
	public function testAConditionalRuleIsMatchedOnTheObjectEnvelope(array $case, bool $verdict, array $trace): void {
		$this->assertSame($verdict, $this->evaluate(case: $case));
		$this->assertSame($trace, $this->trace);
	}//end testAConditionalRuleIsMatchedOnTheObjectEnvelope()

	/**
	 * With no match anywhere every entry is asked in order: authenticated, then the
	 * user override on each entry while walking each group, and the refusal is logged.
	 *
	 * @return void
	 */
	public function testEveryConditionalEntryIsAskedInOrderBeforeARefusal(): void {
		$rules = [
			['group' => 'authenticated', 'match' => ['a' => 1]],
			['group' => 'behandelaars', 'match' => ['b' => 2]],
			['group' => 'public', 'match' => ['c' => 3]],
			['user' => 'ana', 'match' => ['d' => 4]],
		];
		$case  = [
			'auth'      => ['read' => $rules],
			'user'      => ['id' => 'ana', 'groups' => ['behandelaars']],
			'object'    => ['owner' => 'bea', 'organisation' => 'org-1', 'data' => ['title' => 't']],
			'condFalse' => true,
		];

		$this->assertFalse($this->evaluate(case: $case));
		$asked = [];
		foreach ($this->trace as $call) {
			if (isset($call['cond']) === true) {
				$asked[] = $call['cond'][1];
			}
		}

		$this->assertSame([['a' => 1], ['d' => 4], ['d' => 4], ['b' => 2], ['d' => 4], ['c' => 3], ['d' => 4]], $asked);
		$this->assertCount(1, $this->lines);
		$this->assertStringStartsWith('info: [PermissionHandler] Action refused;', $this->lines[0]);
	}//end testEveryConditionalEntryIsAskedInOrderBeforeARefusal()

	/**
	 * The custom-verb event carries the caller, their groups with the derived ones folded in, and the object.
	 *
	 * @return void
	 */
	public function testTheCustomVerbEventCarriesTheCallerTheDerivedGroupsAndTheObject(): void {
		$case = [
			'auth'    => [],
			'user'    => ['id' => 'ana', 'groups' => ['behandelaars']],
			'action'  => 'sign',
			'vote'    => 'record',
			'derived' => ['afgeleid', 'behandelaars'],
			'object'  => ['owner' => 'bea', 'data' => ['title' => 't']],
		];

		$this->assertTrue($this->evaluate(case: $case));
		$this->assertSame(
			[['userManager.get' => 'ana'], ['event' => ['sign', 'ana', ['behandelaars', 'afgeleid'], self::UUID]]],
			$this->trace
		);
	}//end testTheCustomVerbEventCarriesTheCallerTheDerivedGroupsAndTheObject()

	/**
	 * A caller from the session reaches the event by id; a declared verb nobody decides is refused.
	 *
	 * @return void
	 */
	public function testTheCustomVerbEventNamesTheSessionCaller(): void {
		$case = [
			'auth'       => [],
			'user'       => ['id' => 'ana', 'groups' => ['behandelaars']],
			'viaSession' => true,
			'action'     => 'sign',
			'vote'       => 'record',
			'declared'   => ['sign'],
		];

		$this->assertFalse($this->evaluate(case: $case));
		$this->assertSame(
			[['session.getUser' => 'ana'], ['userManager.get' => 'ana'], ['event' => ['sign', 'ana', ['behandelaars'], null]]],
			$this->trace
		);
		$this->assertSame(
			[
				'warning: [PermissionHandler] A declared custom verb has no evaluator; refusing '
				.'{"action":"sign","declaredBy":"zaken-app","schemaId":41,"userId":"ana"}',
			],
			$this->lines
		);
	}//end testTheCustomVerbEventNamesTheSessionCaller()

	/**
	 * A declared verb whose declaration says the rules decide is answered by the schema's block, not refused.
	 *
	 * The matcher answers the block's `match`: yes admits, no refuses, and the
	 * "no evaluator" refusal is not reached either way.
	 *
	 * @return void
	 */
	public function testADeclaredVerbTheRulesDecideIsAnsweredByTheBlock(): void {
		$allowed = [
			'auth'        => ['sign' => [['group' => 'authenticated', 'match' => ['assignee' => '$userId']]]],
			'user'        => ['id' => 'ana', 'groups' => ['behandelaars']],
			'action'      => 'sign',
			'declared'    => ['sign'],
			'rulesDecide' => true,
			'object'      => ['owner' => 'bea', 'data' => ['title' => 't']],
		];
		$refused = $allowed;
		$refused['condFalse'] = true;

		$this->assertTrue($this->evaluate(case: $allowed));
		$this->assertFalse($this->evaluate(case: $refused));
		$this->assertNotContains(
			'warning: [PermissionHandler] A declared custom verb has no evaluator; refusing '
				.'{"action":"sign","declaredBy":"zaken-app","schemaId":41,"userId":"ana"}',
			$this->lines
		);
	}//end testADeclaredVerbTheRulesDecideIsAnsweredByTheBlock()

	/**
	 * An enforced deny is decided before the caller is resolved, so it sees no user id
	 * and resolves the session itself.
	 *
	 * The private scope and the deny pass take a null user id for a session caller and
	 * resolve it on their own. Resolving the caller first (reordering the `??` chain in
	 * evaluatePermission) would change these traces.
	 *
	 * @return void
	 */
	public function testTheEnforcedDenySeesNoCallerYet(): void {
		$case = [
			'auth'       => ['read' => ['behandelaars'], 'deny' => ['read' => [['user' => 'ana']]]],
			'user'       => ['id' => 'ana', 'groups' => ['behandelaars']],
			'viaSession' => true,
		];

		$this->assertFalse($this->evaluate(case: $case));
		$this->assertSame([['session.getUser' => 'ana'], ['userManager.get' => 'ana']], $this->trace);
		$this->assertSame(
			[
				'info: [PermissionHandler] Action denied by an explicit deny rule '
				.'{"schemaId":41,"action":"read","userId":null,"principal":"user:ana","rule":{"user":"ana"}}',
			],
			$this->lines
		);
	}//end testTheEnforcedDenySeesNoCallerYet()

	/**
	 * A staged deny resolves the session on its own, and the caller is resolved from the session afterwards.
	 *
	 * @return void
	 */
	public function testTheStagedDenySeesNoCallerYet(): void {
		$case = [
			'auth'       => ['read' => ['x'], 'deny' => ['read' => ['behandelaars']]],
			'user'       => ['id' => 'ana', 'groups' => ['behandelaars']],
			'viaSession' => true,
			'denyMode'   => DenyEnforcementMode::MODE_STAGING,
		];

		$this->assertFalse($this->evaluate(case: $case));
		$this->assertSame(
			[
				['session.getUser' => 'ana'],
				['userManager.get' => 'ana'],
				['session.getUser' => 'ana'],
				['session.getUser' => 'ana'],
				['userManager.get' => 'ana'],
			],
			$this->trace
		);
		$this->assertCount(2, $this->lines);
		$this->assertStringStartsWith('warning: [DenyEnforcementMode] A deny rule would refuse this action; staging', $this->lines[0]);
	}//end testTheStagedDenySeesNoCallerYet()

	/**
	 * The private scope answers before the caller is resolved, so the session is read once.
	 *
	 * @return void
	 */
	public function testThePrivateScopeAnswersBeforeTheCallerIsResolved(): void {
		$case = [
			'auth'       => ['read' => ['behandelaars']],
			'user'       => ['id' => 'bea', 'groups' => []],
			'viaSession' => true,
			'object'     => ['owner' => 'bea', 'authorization' => ['scope' => ObjectScopeResolver::SCOPE_PRIVATE]],
		];

		$this->assertTrue($this->evaluate(case: $case));
		$this->assertSame([['session.getUser' => 'bea'], ['userManager.get' => 'bea']], $this->trace);
	}//end testThePrivateScopeAnswersBeforeTheCallerIsResolved()

	/**
	 * Group lists with pseudo-groups, an empty id, duplicates and string keys.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool, 2: list<string>}>
	 */
	public static function unusualGroupLists(): array {
		return [
			'pseudo-groups, an empty id and duplicates are refused' => [
				['auth' => ['read' => ['niemand']], 'user' => ['id' => 'ana', 'groups' => ['authenticated', '', 'public', 'x', 'x']], 'derived' => ['x', 'y']],
				false,
				[
					self::REFUSED.'{"schemaId":41,"objectUuid":null,"action":"read","userId":"ana",'
					.'"principals":["authenticated","","public","x","y"],"rule":["niemand"],"reason":"the rule for this verb does not name this caller"}',
				],
			],
			'membership of public grants without inheritance' => [
				['auth' => ['read' => ['public'], 'inheritFromPublic' => false], 'user' => ['id' => 'ana', 'groups' => ['public']]],
				true,
				[],
			],
			'string keys still grant'         => [
				['auth' => ['read' => ['b']], 'user' => ['id' => 'ana', 'groups' => ['k' => 'a', 'l' => 'b']]],
				true,
				[],
			],
			'string keys are logged as given' => [
				['auth' => ['read' => ['z']], 'user' => ['id' => 'ana', 'groups' => ['k' => 'a', 'l' => 'b']]],
				false,
				[
					self::REFUSED.'{"schemaId":41,"objectUuid":null,"action":"read","userId":"ana",'
					.'"principals":{"k":"a","l":"b"},"rule":["z"],"reason":"the rule for this verb does not name this caller"}',
				],
			],
		];
	}//end unusualGroupLists()

	/**
	 * Unusual group lists give the recorded verdict and log.
	 *
	 * @param array<string, mixed> $case    The case
	 * @param bool                 $verdict The expected verdict
	 * @param list<string>         $lines   The expected log lines
	 *
	 * @return void
	 */
	#[DataProvider('unusualGroupLists')]
	public function testUnusualGroupListsGiveTheRecordedVerdict(array $case, bool $verdict, array $lines): void {
		$this->assertSame($verdict, $this->evaluate(case: $case));
		$this->assertSame($lines, $this->lines);
	}//end testUnusualGroupListsGiveTheRecordedVerdict()

	/**
	 * String-keyed groups reach the custom-verb event unchanged.
	 *
	 * @return void
	 */
	public function testStringKeyedGroupsReachTheEventUnchanged(): void {
		$case = ['auth' => [], 'user' => ['id' => 'ana', 'groups' => ['k' => 'a']], 'action' => 'sign', 'vote' => 'record'];

		$this->assertTrue($this->evaluate(case: $case));
		$this->assertSame([['userManager.get' => 'ana'], ['event' => ['sign', 'ana', ['k' => 'a'], null]]], $this->trace);
	}//end testStringKeyedGroupsReachTheEventUnchanged()

	/**
	 * A listener that throws an Error is not swallowed.
	 *
	 * @return void
	 */
	public function testAListenerErrorPropagates(): void {
		$this->expectException(Error::class);
		$this->expectExceptionMessage('listener error');

		$this->evaluate(
			case: ['auth' => ['sign' => ['behandelaars']], 'user' => ['id' => 'ana', 'groups' => ['behandelaars']], 'action' => 'sign', 'vote' => 'error']
		);
	}//end testAListenerErrorPropagates()

	/**
	 * A failing user manager is not swallowed.
	 *
	 * @return void
	 */
	public function testAUserManagerFailurePropagates(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('user manager down');

		$this->evaluate(case: ['auth' => ['read' => ['x']], 'user' => ['id' => 'ana', 'groups' => ['behandelaars']], 'umThrows' => true]);
	}//end testAUserManagerFailurePropagates()

	/**
	 * Run evaluatePermission() for one case, recording the trace and the log.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return bool The verdict
	 */
	private function evaluate(array $case): bool {
		$this->trace = [];
		$this->lines = [];

		$schema = new Schema();
		$schema->setId(41);
		$schema->setTitle('Zaak');
		$schema->setAuthorization($case['auth']);

		$object = null;
		if (isset($case['object']) === true) {
			$object = new ObjectEntity();
			$object->setUuid(self::UUID);
			$object->setObject($case['object']['data'] ?? ['title' => 'een zaak']);
			$object->setOrganisation($case['object']['organisation'] ?? null);
			$object->setOwner($case['object']['owner']);
			$object->setAuthorization($case['object']['authorization'] ?? null);
		}

		$userId = null;
		if (is_array($case['user']) === true && ($case['viaSession'] ?? false) === false) {
			$userId = $case['user']['id'];
		}

		if ($case['user'] === 'ghost') {
			$userId = 'ghost';
		}

		$method = new ReflectionMethod(PermissionHandler::class, 'evaluatePermission');

		return $method->invoke(
			$this->handler(case: $case),
			(new PermissionAsk(schema: $schema, action: ($case['action'] ?? 'read')))
				->askedBy(userId: $userId, objectOwner: $object?->getOwner())
				->about(object: $object, register: null)
		);
	}//end evaluate()

	/**
	 * A handler wired the way the case says.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return PermissionHandler
	 */
	private function handler(array $case): PermissionHandler {
		$lines  = &$this->lines;
		$logger = new class($lines) extends AbstractLogger {
			/**
			 * Keep a reference to the test's log lines.
			 *
			 * @param list<string> $lines The lines
			 */
			public function __construct(private array &$lines) {
			}//end __construct()

			/**
			 * Record a log line without file and line.
			 *
			 * @param mixed             $level   The level
			 * @param string|Stringable $message The message
			 * @param array             $context The context
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context=[]): void {
				unset($context['file'], $context['line']);
				$this->lines[] = $level.': '.$message.' '.json_encode($context);
			}//end log()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnArgument(2);
		$appConfig->method('getValueString')->willReturn($case['denyMode'] ?? DenyEnforcementMode::MODE_ENFORCING);

		$derived = ($case['derived'] ?? []);

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			userSession: $this->userSession(case: $case),
			userManager: $this->userManager(case: $case),
			groupManager: $this->groupManager(case: $case),
			schemaMapper: $this->createMock(SchemaMapper::class),
			objectEntityMapper: $this->createMock(MagicMapper::class),
			conditionMatcher: $this->conditionMatcher(answer: (($case['condFalse'] ?? false) === false)),
			appConfig: $appConfig,
			logger: $logger,
			container: $this->container(),
			eventDispatcher: $this->eventDispatcher(vote: ($case['vote'] ?? null)),
			objectScopeResolver: new ObjectScopeResolver(),
			denyResolver: new DenyResolver(matcher: new DenyEntryMatcher()),
			denyEnforcementMode: new DenyEnforcementMode(appConfig: $appConfig, logger: $logger),
			permissionCatalogue: $this->catalogue(declared: ($case['declared'] ?? []), rulesDecide: ($case['rulesDecide'] ?? false)),
			derivedGrantStore: $this->derivedStore(derived: $derived),
			derivedGrantResolver: $this->derivedResolver(derived: $derived)
		);
	}//end handler()

	/**
	 * A matcher that records what it is asked and answers the same each time.
	 *
	 * @param bool $answer The answer
	 *
	 * @return ConditionMatcher
	 */
	private function conditionMatcher(bool $answer): ConditionMatcher {
		$matcher = $this->createMock(ConditionMatcher::class);
		$matcher->method('objectMatchesConditions')->willReturnCallback(
			function (array $object, array $match) use ($answer): bool {
				$this->trace[] = ['cond' => [$object, $match]];
				return $answer;
			}
		);

		return $matcher;
	}//end conditionMatcher()

	/**
	 * A session holding the case's user, or nobody.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return IUserSession
	 */
	private function userSession(array $case): IUserSession {
		$user = null;
		if (is_array($case['user']) === true) {
			$user = $this->user(uid: $case['user']['id']);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(
			function () use ($user): ?IUser {
				if ($user !== null) {
					$this->trace[] = ['session.getUser' => $user->getUID()];
				}

				return $user;
			}
		);

		return $session;
	}//end userSession()

	/**
	 * A user manager that knows the case's user, or fails when the case says so.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return IUserManager
	 */
	private function userManager(array $case): IUserManager {
		$known = null;
		if (is_array($case['user']) === true) {
			$known = $this->user(uid: $case['user']['id']);
		}

		$fails   = ($case['umThrows'] ?? false);
		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(
			function (string $uid) use ($known, $fails): ?IUser {
				$this->trace[] = ['userManager.get' => $uid];
				if ($fails === true) {
					throw new RuntimeException('user manager down');
				}

				if ($known !== null && $known->getUID() === $uid) {
					return $known;
				}

				return null;
			}
		);

		return $manager;
	}//end userManager()

	/**
	 * A group manager answering the case's groups.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return IGroupManager
	 */
	private function groupManager(array $case): IGroupManager {
		$groups = [];
		if (is_array($case['user']) === true) {
			$groups = $case['user']['groups'];
		}

		$manager = $this->createMock(IGroupManager::class);
		$manager->method('getUserGroupIds')->willReturn($groups);
		$manager->method('isAdmin')->willReturn(in_array('admin', $groups, true));

		return $manager;
	}//end groupManager()

	/**
	 * A user with an id.
	 *
	 * @param string $uid The id
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * A container whose register mapper finds no register.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('getFirstRegisterWithSchema')->willReturn(null);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registerMapper): mixed {
				if ($id === RegisterMapperInterface::class) {
					return $registerMapper;
				}

				throw new RuntimeException('nothing registered for '.$id);
			}
		);

		return $container;
	}//end container()

	/**
	 * A dispatcher whose listener records the event and stays silent or throws an Error; or none.
	 *
	 * @param string|null $vote `record`, `error` or null for no dispatcher
	 *
	 * @return IEventDispatcher|null
	 */
	private function eventDispatcher(?string $vote): ?IEventDispatcher {
		if ($vote === null) {
			return null;
		}

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function ($event) use ($vote): void {
				if ($event instanceof CustomScopeEvaluatingEvent === false) {
					return;
				}

				$this->trace[] = ['event' => [$event->getAction(), $event->getUserId(), $event->getUserGroups(), $event->getObject()?->getUuid()]];
				if ($vote === 'error') {
					throw new Error('listener error');
				}
			}
		);

		return $dispatcher;
	}//end eventDispatcher()

	/**
	 * A catalogue declaring the given custom verbs for another app.
	 *
	 * @param list<string> $declared The declared verbs
	 *
	 * @return PermissionCatalogue
	 */
	private function catalogue(array $declared, bool $rulesDecide = false): PermissionCatalogue {
		$catalogue = $this->createMock(PermissionCatalogue::class);
		$catalogue->method('declarationFor')->willReturnCallback(
			static function (string $verb) use ($declared, $rulesDecide): ?array {
				if (in_array($verb, $declared, true) === false) {
					return null;
				}

				return ['canonical' => false, 'app' => 'zaken-app', 'rulesDecide' => $rulesDecide];
			}
		);

		return $catalogue;
	}//end catalogue()

	/**
	 * A derived-grant store that holds one grant when the case derives groups.
	 *
	 * @param list<string> $derived The derived groups
	 *
	 * @return DerivedGrantStore
	 */
	private function derivedStore(array $derived): DerivedGrantStore {
		$store = $this->createMock(DerivedGrantStore::class);
		$grants = [];
		if ($derived !== []) {
			$grants = [['group' => 'derived']];
		}

		$store->method('grantsFor')->willReturn($grants);

		return $store;
	}//end derivedStore()

	/**
	 * A derived-grant resolver answering the case's groups.
	 *
	 * @param list<string> $derived The derived groups
	 *
	 * @return DerivedGrantResolver
	 */
	private function derivedResolver(array $derived): DerivedGrantResolver {
		$resolver = $this->createMock(DerivedGrantResolver::class);
		$resolver->method('groupsFor')->willReturn($derived);

		return $resolver;
	}//end derivedResolver()
}//end class
