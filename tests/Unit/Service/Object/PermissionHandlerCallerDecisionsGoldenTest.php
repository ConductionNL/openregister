<?php

/**
 * PermissionHandler answers denials, provenance and the private scope for every caller as recorded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Walks blocks, callers, objects and deny modes through denialFor(), provenanceFor() and hasPermission().
 *
 * The recording was made on the code before these units were split.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun\FlowRunMapperSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ProvenanceResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ProvenanceRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ProvenanceOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RoleActionMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StagedDenial::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\AppPrincipalContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ProvenanceDenials::class)]
class PermissionHandlerCallerDecisionsGoldenTest extends TestCase {

	private const GOLDEN = __DIR__.'/../../../fixtures/permission-handler/caller-decisions-golden.json';

	private const GROUPS = ['alice' => ['editors'], 'root' => ['admin'], 'bob' => ['staff', 'editors']];

	private const ACTIONS = ['read', 'update', 'create'];

	/**
	 * What was logged during the current case.
	 *
	 * @var array<int, array>
	 */
	private array $logged = [];

	/**
	 * The blocks the cases run.
	 *
	 * @return array<string, array|null>
	 */
	private static function blocks(): array {
		$pass = ['pass' => true];
		$fail = ['pass' => false];

		return [
			'none'             => null,
			'grants'           => ['read' => ['editors'], 'update' => ['staff']],
			'deny group'       => ['read' => ['editors'], 'deny' => ['read' => ['editors']]],
			'deny user'        => ['read' => ['editors'], 'deny' => ['read' => ['user:alice']]],
			'deny public'      => ['read' => ['public'], 'deny' => ['read' => ['public']]],
			'deny match pass'  => ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => $pass]]]],
			'deny match fail'  => ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => $fail]]]],
			'deny unknown key' => ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => ['unknown' => true]]]]],
			'deny bad match'   => ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => 'x']]]],
			'deny second rule' => ['read' => ['editors'], 'deny' => ['read' => [['group' => 'editors', 'match' => $fail], ['group' => 'staff', 'match' => $pass]]]],
			'private'          => ['scope' => 'private', 'read' => ['editors'], 'update' => ['editors']],
			'private owner'    => ['scope' => 'private', 'ownerGroup' => 'staff', 'read' => ['staff']],
		];
	}//end blocks()

	private function newHandler(array $caller): PermissionHandler {
		$users = [];
		foreach (array_keys(self::GROUPS) as $uid) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[$uid] = $user;
		}

		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($users[$caller['session']] ?? null);
		$manager = $this->createStub(IUserManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));
		$groups = $this->createStub(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array('admin', (self::GROUPS[$uid] ?? []), true));
		$groups->method('getUserGroupIds')->willReturnCallback(static fn (IUser $user): array => self::GROUPS[$user->getUID()]);

		$matcher = $this->createStub(ConditionMatcher::class);
		$matcher->method('objectMatchesConditions')->willReturnCallback(
			static fn (array $object, array $match): bool => (($match['pass'] ?? false) === true)
		);
		$matcher->method('namesUnknownMetadata')->willReturnCallback(
			static fn (array $match): bool => isset($match['unknown'])
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (str_contains($key, 'deny') === true ? $caller['mode'] : $default)
		);

		$registers = $this->createStub(RegisterMapper::class);
		$registers->method('getFirstRegisterWithSchema')->willReturn(null);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): ?RegisterMapper => ($id === RegisterMapperInterface::class ? $registers : null)
		);

		$logger = $this->createStub(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $manager,
			groupManager: $groups,
			schemaMapper: $this->createStub(SchemaMapper::class),
			objectEntityMapper: $this->createStub(MagicMapper::class),
			conditionMatcher: $matcher,
			appConfig: $appConfig,
			logger: $logger,
			container: $container
		);
	}//end newHandler()

	private function schemaWith(?array $block): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setAuthorization($block);

		return $schema;
	}//end schemaWith()

	private function objectWith(?array $block, ?string $owner): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('11111111-2222-3333-4444-555555555555');
		$object->setObject(['title' => 'x']);
		$object->setOwner($owner);
		$object->setAuthorization($block);

		return $object;
	}//end objectWith()

	/**
	 * The call's answer, or the class it threw, with what it logged.
	 *
	 * @param callable $call The call.
	 *
	 * @return array{answer: mixed, logged: array}
	 */
	private function answer(callable $call): array {
		$this->logged = [];
		try {
			$answer = $call();
		} catch (Throwable $e) {
			$answer = get_class($e);
		}

		return ['answer' => $answer, 'logged' => $this->logged];
	}//end answer()

	/**
	 * Every question for one block and caller.
	 *
	 * @param array|null $block  The block.
	 * @param array      $caller The caller, mode and object choice.
	 *
	 * @return array<string, array>
	 */
	private function questions(?array $block, array $caller): array {
		$schema  = $this->schemaWith($block);
		$object  = null;
		if ($caller['object'] !== 'none') {
			$ownBlock = (str_ends_with($caller['object'], 'own block') === true ? $block : null);
			$object   = $this->objectWith($ownBlock, (str_starts_with($caller['object'], 'foreign') === true ? 'ghost' : 'bob'));
		}

		$userId  = $caller['user'];
		$answers = [];
		foreach (self::ACTIONS as $action) {
			$handler = $this->newHandler($caller);
			$answers["denial $action"] = $this->answer(
				static fn () => $handler->denialFor(
					question: (new DenialQuestion(authorization: $block, action: $action))->about(principals: [], object: $object),
					userId: $userId
				)
			);
			$answers["allowed $action"] = $this->answer(
				fn () => $this->newHandler($caller)->hasPermission(ask: (new PermissionAsk(schema: $schema, action: $action))->askedBy(userId: $userId, objectOwner: null)->about(object: $object, register: null))
			);
		}

		$handler = $this->newHandler($caller);
		$answers['provenance'] = $this->answer(
			static fn () => $handler->provenanceFor(request: new ProvenanceRequest(schema: $schema, actions: self::ACTIONS, userId: $userId, object: $object))
		);

		return $answers;
	}//end questions()

	/**
	 * The hash of every session and explicit caller's answers for one block, mode and object.
	 *
	 * @param array|null $block The block.
	 * @param array      $cell  The mode and object choice.
	 *
	 * @return string The hash.
	 */
	private function recordCallers(?array $block, array $cell): string {
		$answers = [];
		foreach ([null, 'alice', 'root', 'bob'] as $session) {
			foreach ([null, 'alice', 'bob', 'root', 'ghost'] as $user) {
				$answers[] = $this->questions($block, array_merge($cell, ['session' => $session, 'user' => $user]));
			}
		}

		return sha1(json_encode($answers, JSON_THROW_ON_ERROR));
	}//end recordCallers()

	/**
	 * Every case.
	 *
	 * @return array<string, array>
	 */
	private function record(): array {
		$recording = [];
		foreach (self::blocks() as $blockName => $block) {
			foreach (['enforcing', 'staging', 'off'] as $mode) {
				foreach (['none', 'plain', 'own block', 'foreign', 'foreign own block'] as $objectKind) {
					$recording["$blockName|$mode|$objectKind"] = $this->recordCallers($block, ['mode' => $mode, 'object' => $objectKind]);
				}
			}
		}

		return $recording;
	}//end record()

	public function testEveryCallerIsAnsweredAsRecorded(): void {
		$recording = $this->record();
		if (getenv('RECORD_GOLDEN') === 'caller-decisions') {
			file_put_contents(self::GOLDEN, json_encode($recording, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
		}

		$golden = json_decode((string) file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame([], array_keys(array_diff_assoc($recording, $golden)), 'Cases answering differently from the recording.');
		$this->assertSame(array_keys($golden), array_keys($recording));
	}//end testEveryCallerIsAnsweredAsRecorded()
}//end class
