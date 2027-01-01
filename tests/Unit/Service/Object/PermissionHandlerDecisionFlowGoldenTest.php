<?php

/**
 * PermissionHandler caches, reports, elevates and filters as recorded.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectAction\ActionElevation;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Walks hasPermission() repeats, the events it fires, the bulk filter and the reader list.
 *
 * The recording was made on the code before these units were split.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ActionEvaluatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\CustomScopeEvaluatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\CustomScopeEvaluatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionsDeclaringEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ActionElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ElevatedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftSubject::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\AppPrincipalContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionWriteElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class PermissionHandlerDecisionFlowGoldenTest extends TestCase {

	private const GOLDEN = __DIR__.'/../../../fixtures/permission-handler/decision-flow-golden.json';

	private const GROUPS = ['alice' => ['editors'], 'root' => ['admin'], 'bob' => ['staff']];

	/**
	 * What the current case logged and dispatched.
	 *
	 * @var array<int, array>
	 */
	private array $trace = [];

	/**
	 * The blocks hasPermission() runs.
	 *
	 * @return array<string, array|null>
	 */
	private static function blocks(): array {
		return [
			'none'     => null,
			'grants'   => ['read' => ['editors'], 'update' => ['staff'], 'approve' => ['editors']],
			'match'    => ['read' => [['group' => 'editors', 'match' => ['pass' => true]]]],
			'deny'     => ['read' => ['editors'], 'deny' => ['read' => ['editors']]],
			'private'  => ['scope' => 'private', 'read' => ['editors']],
		];
	}//end blocks()

	private function users(): array {
		$users = [];
		foreach (array_keys(self::GROUPS) as $uid) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$users[$uid] = $user;
		}

		return $users;
	}//end users()

	private function dispatcher(array $world): IEventDispatcher {
		$dispatcher = $this->createStub(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event) use ($world): void {
				$this->trace[] = $this->described($event);
				$listener = ($world['listener'] ?? 'none');
				if ($event instanceof CustomScopeEvaluatingEvent === true) {
					match ($listener) {
						'allow' => $event->allow(),
						'deny'  => $event->deny(),
						'throw' => throw new RuntimeException('listener down'),
						default => null,
					};
				}

				if ($listener === 'telemetry down' && $event instanceof CustomScopeEvaluatingEvent === false) {
					throw new RuntimeException('telemetry down');
				}
			}
		);

		return $dispatcher;
	}//end dispatcher()

	private function described(Event $event): array {
		if ($event instanceof ActionEvaluatedEvent === true) {
			return ['action event', $event->getAction(), $event->isGranted(), $event->getActor(), $event->getObject()?->getUuid()];
		}

		if ($event instanceof CustomScopeEvaluatedEvent === true) {
			return ['scope event', $event->getAction(), $event->getUserId(), $event->getVerdict(), $event->isFromListener()];
		}

		if ($event instanceof CustomScopeEvaluatingEvent === true) {
			return ['scope ask', $event->getAction(), $event->getUserId(), $event->getUserGroups(), $event->getObject()?->getUuid()];
		}

		return [get_class($event)];
	}//end described()

	private function container(array $world): ContainerInterface {
		$registers = $this->createStub(RegisterMapper::class);
		if (($world['broken registers'] ?? false) === true) {
			$registers->method('getFirstRegisterWithSchema')->willReturn(7);
			$registers->method('find')->willThrowException(new RuntimeException('down'));
		}

		$organisations = $this->createStub(OrganisationService::class);
		$organisations->method('getUserActiveOrganisations')->willReturn(($world['orgs'] ?? []));
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === RegisterMapperInterface::class ? $registers : $organisations)
		);

		return $container;
	}//end container()

	private function schemas(array $world): SchemaMapper {
		$schemas = $this->createStub(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function ($id) use ($world): Schema {
				if ((string) $id === '404') {
					throw new DoesNotExistException('gone');
				}

				if ((string) $id === '500') {
					throw new RuntimeException('down');
				}

				$schema = new Schema();
				$schema->setId((int) $id);
				$schema->setAuthorization(($world['block'] ?? null));

				return $schema;
			}
		);

		return $schemas;
	}//end schemas()

	private function newHandler(array $world): PermissionHandler {
		$users   = $this->users();
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn(($users[$world['session'] ?? ''] ?? null));
		$manager = $this->createStub(IUserManager::class);
		$manager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($users[$uid] ?? null));
		$groups = $this->createStub(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array('admin', (self::GROUPS[$uid] ?? []), true));
		$groups->method('getUserGroupIds')->willReturnCallback(static fn (IUser $user): array => self::GROUPS[$user->getUID()]);
		$editors = $this->createStub(IGroup::class);
		$editors->method('getUsers')->willReturn([$users['alice'], $users['bob']]);
		$groups->method('get')->willReturnCallback(static fn (string $gid): ?IGroup => ($gid === 'editors' ? $editors : null));

		$matcher = $this->createStub(ConditionMatcher::class);
		$matcher->method('objectMatchesConditions')->willReturnCallback(
			static fn (array $object, array $match): bool => (($object['title'] ?? '') === 'x')
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => (str_contains($key, 'deny') === true ? 'enforcing' : $default)
		);

		$mapper = $this->createStub(MagicMapper::class);
		$mapper->method('findMultipleAcrossAllMagicTables')->willReturn(($world['objects'] ?? []));

		$logger = $this->createStub(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->trace[] = [$level, $message];
				}
			);
		}

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $manager,
			groupManager: $groups,
			schemaMapper: $this->schemas($world),
			objectEntityMapper: $mapper,
			conditionMatcher: $matcher,
			appConfig: $appConfig,
			logger: $logger,
			container: $this->container($world),
			eventDispatcher: (isset($world['listener']) === true ? $this->dispatcher($world) : null)
		);
	}//end newHandler()

	private function objectOf(string $kind): ?ObjectEntity {
		if ($kind === 'none') {
			return null;
		}

		$object = new ObjectEntity();
		$object->setUuid(($kind === 'no uuid' ? null : 'u-1'));
		$object->setRegister('3');
		$object->setObject(['title' => 'x']);
		$object->setOwner('bob');
		if ($kind === 'own block') {
			$object->setAuthorization(['read' => ['staff']]);
		}

		if ($kind === 'draft') {
			$object->setStatus('draft');
		}

		return $object;
	}//end objectOf()

	/**
	 * The call's answer, or the class it threw, with what it logged and dispatched.
	 *
	 * @param callable $call The call.
	 *
	 * @return array{answer: mixed, trace: array}
	 */
	private function answer(callable $call): array {
		$this->trace = [];
		try {
			$answer = $call();
		} catch (Throwable $e) {
			$answer = get_class($e);
		}

		return ['answer' => $answer, 'trace' => $this->trace];
	}//end answer()

	/**
	 * Three identical questions to one handler, a changed object between the second and third.
	 *
	 * @param array $world The handler's world.
	 * @param array $ask   The block, action, user, owner, object kind and register.
	 *
	 * @return array The answers.
	 */
	private function repeats(array $world, array $ask): array {
		$handler = $this->newHandler($world);
		$schema  = new Schema();
		$schema->setId(($ask['no schema id'] ?? false) === true ? null : 5);
		$schema->setAuthorization($ask['block']);
		$object = $this->objectOf($ask['object']);
		$call   = static fn (): bool => $handler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: $ask['action']))
				->askedBy(userId: $ask['user'], objectOwner: $ask['owner'])
				->about(object: $object, register: $ask['register']),
			_rbac: $ask['rbac']
		);

		$answers = [$this->answer($call), $this->answer($call)];
		$object?->setObject(['title' => 'y']);
		$answers[] = $this->answer($call);

		return $answers;
	}//end repeats()

	/**
	 * Every hasPermission() case for one block.
	 *
	 * @param array|null $block The block.
	 *
	 * @return array<string, string>
	 */
	private function recordDecisions(?array $block): array {
		$cases = [];
		foreach (['read', 'update', 'approve'] as $action) {
			foreach (['none', 'plain', 'no uuid', 'own block', 'draft'] as $kind) {
				foreach (['none', 'allow', 'deny', 'throw', 'telemetry down', 'no dispatcher'] as $listener) {
					$answers = [];
					foreach ([[null, 'alice'], ['alice', 'alice'], ['bob', null], [null, null], ['root', null], [null, 'root'], ['ghost', 'alice']] as [$user, $session]) {
						foreach ([null, 'alice'] as $owner) {
							foreach ([null, '3'] as $register) {
								$world = ['session' => $session];
								if ($listener !== 'no dispatcher') {
									$world['listener'] = $listener;
								}

								$answers[] = $this->repeats(
									$world,
									['block' => $block, 'action' => $action, 'user' => $user, 'owner' => $owner, 'object' => $kind, 'register' => $register, 'rbac' => true]
								);
							}
						}
					}

					$cases["$action|$kind|$listener"] = sha1(json_encode($answers, JSON_THROW_ON_ERROR));
				}//end foreach
			}//end foreach
		}//end foreach

		return $cases;
	}//end recordDecisions()

	/**
	 * The frames around hasPermission(): no rbac, a system operation, an elevation, a schema without id.
	 *
	 * @return array<string, array>
	 */
	private function recordFrames(): array {
		$ask = ['block' => ['read' => ['staff']], 'action' => 'update', 'user' => 'alice', 'owner' => null, 'object' => 'plain', 'register' => null, 'rbac' => true];
		$world = ['session' => 'alice', 'listener' => 'none'];
		$entry = [['register' => '3', 'schema' => '5', 'verbs' => ['update']]];

		return [
			'no rbac'      => $this->repeats($world, array_merge($ask, ['rbac' => false])),
			'system'       => (new SystemOperationContext())->run(fn (): array => $this->repeats($world, $ask)),
			'no schema id' => $this->repeats($world, array_merge($ask, ['no schema id' => true])),
			'elevated'     => ObjectActionElevationScope::run(new ActionElevation('a', 'alice', $entry), fn (): array => $this->repeats($world, $ask)),
			'elevated by register' => ObjectActionElevationScope::run(
				new ActionElevation('a', 'alice', $entry),
				fn (): array => $this->repeats($world, array_merge($ask, ['object' => 'none', 'register' => '3']))
			),
			'elevated deny' => ObjectActionElevationScope::run(
				new ActionElevation('a', 'alice', $entry),
				fn (): array => $this->repeats($world, array_merge($ask, ['block' => ['update' => ['editors'], 'deny' => ['update' => ['editors']]]]))
			),
			'elevated other register' => ObjectActionElevationScope::run(
				new ActionElevation('a', 'alice', $entry),
				fn (): array => $this->repeats($world, array_merge($ask, ['object' => 'none', 'register' => '4']))
			),
		];
	}//end recordFrames()

	private function bulkObject(string $uuid, array $fields): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['title' => 'x']);
		foreach ($fields as $name => $value) {
			$object->{'set'.ucfirst($name)}($value);
		}

		return $object;
	}//end bulkObject()

	/**
	 * What the bulk filter keeps.
	 *
	 * @return array<string, array>
	 */
	private function recordBulk(): array {
		$objects = [
			$this->bulkObject('editable', ['schema' => '5', 'owner' => 'bob']),
			$this->bulkObject('own', ['schema' => '5', 'owner' => 'alice']),
			$this->bulkObject('no schema', ['owner' => 'bob']),
			$this->bulkObject('schema gone', ['schema' => '404']),
			$this->bulkObject('org a', ['schema' => '5', 'owner' => 'alice', 'organisation' => 'org-a']),
			$this->bulkObject('org b', ['schema' => '5', 'owner' => 'alice', 'organisation' => 'org-b']),
			$this->bulkObject('draft', ['schema' => '5', 'owner' => 'bob', 'status' => 'draft']),
			$this->bulkObject('own draft', ['schema' => '5', 'owner' => 'alice', 'status' => 'draft']),
		];

		$cases = [];
		foreach ([null, 'alice', 'root', 'bob'] as $session) {
			foreach ([[], ['org-a']] as $orgs) {
				foreach (['none' => null, 'editors' => ['delete' => ['editors']]] as $blockName => $block) {
					foreach ([[true, true], [true, false], [false, true], [false, false]] as [$rbac, $tenancy]) {
						$world   = ['session' => $session, 'orgs' => $orgs, 'objects' => $objects, 'block' => $block];
						$handler = $this->newHandler($world);
						$name    = ($session ?? 'anon').'|'.($orgs[0] ?? 'no org')."|$blockName|".(int) $rbac.(int) $tenancy;
						$cases[$name] = $this->answer(
							static fn (): array => $handler->filterUuidsForPermissions(uuids: ['any'], _rbac: $rbac, _multitenancy: $tenancy)
						);
					}
				}
			}
		}

		$broken = $this->bulkObject('down', ['schema' => '500']);
		$handler = $this->newHandler(['session' => 'alice', 'objects' => [$broken]]);
		$cases['schema lookup down'] = $this->answer(
			static fn (): array => $handler->filterUuidsForPermissions(uuids: ['any'], _rbac: true, _multitenancy: false)
		);

		return $cases;
	}//end recordBulk()

	/**
	 * Who may read an object.
	 *
	 * @return array<string, array>
	 */
	private function recordReaders(): array {
		$cases = [];
		$blocks = [
			'none'   => null,
			'groups' => ['read' => ['editors']],
			'public' => ['read' => ['public']],
			'admin'  => ['read' => ['admin']],
			'empty'  => ['update' => ['editors']],
		];
		foreach ($blocks as $blockName => $block) {
			foreach (['bob', '', null] as $owner) {
				foreach (['5', '404', '500', null] as $schemaId) {
					$object = $this->bulkObject('r', ['owner' => $owner, 'schema' => $schemaId]);
					$handler = $this->newHandler(['block' => $block]);
					$cases["$blockName|".($owner ?? 'null').'|'.($schemaId ?? 'null')] = $this->answer(
						static fn (): array => $handler->getReadableByUsers($object)
					);
				}
			}
		}

		$object  = $this->bulkObject('r', ['owner' => 'bob', 'schema' => '5']);
		$handler = $this->newHandler(['broken registers' => true]);
		$cases['unresolvable'] = $this->answer(static fn (): array => $handler->getReadableByUsers($object));

		return $cases;
	}//end recordReaders()

	/**
	 * A read list of only the owner sentinel targets the owner alone; mixed with a group it adds that group.
	 *
	 * @return void
	 */
	public function testAnOwnerOnlyReadTargetsTheOwnerAlone(): void {
		$object = $this->bulkObject('r', ['owner' => 'carol', 'schema' => '5']);

		$ownerOnly = $this->newHandler(['block' => ['read' => ['@creator']]]);
		$this->assertSame(['carol'], $ownerOnly->getReadableByUsers($object));

		$withGroup = $this->newHandler(['block' => ['read' => ['@creator', 'editors']]]);
		$this->assertSame(['alice', 'bob', 'carol'], $withGroup->getReadableByUsers($object));

		$open = $this->newHandler(['block' => ['update' => ['editors']]]);
		$this->assertSame([], $open->getReadableByUsers($object), 'no read rule is still no targeted list');
	}//end testAnOwnerOnlyReadTargetsTheOwnerAlone()

	/**
	 * A read open to every signed-in user has no targeted list, like `public`; a named group still targets.
	 *
	 * `authenticated` is not a Nextcloud group. Resolved as one it had no members, so the
	 * list held the owner alone and a watcher who could read the object was dropped as
	 * having lost read on the first notification.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function testAnAuthenticatedReadIsABroadcastNotTheOwnerAlone(): void {
		$object = $this->bulkObject('r', ['owner' => 'carol', 'schema' => '5']);

		$authenticated = $this->newHandler(['block' => ['read' => ['authenticated']]]);
		$this->assertSame([], $authenticated->getReadableByUsers($object));

		$withGroup = $this->newHandler(['block' => ['read' => ['editors', 'authenticated']]]);
		$this->assertSame([], $withGroup->getReadableByUsers($object), 'authenticated beside a group still admits every signed-in user');

		$group = $this->newHandler(['block' => ['read' => ['editors']]]);
		$this->assertSame(['alice', 'bob', 'carol'], $group->getReadableByUsers($object), 'control: a named group still targets its members and the owner');
	}//end testAnAuthenticatedReadIsABroadcastNotTheOwnerAlone()

	/**
	 * Only a schema that resolves and names no reader groups reads as open.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function testReadsAreOpenOnlyForAnUnrestrictedSchema(): void {
		$object = $this->bulkObject('r', ['owner' => 'carol', 'schema' => '5']);

		$this->assertTrue($this->newHandler(['block' => ['update' => ['editors']]])->readsAreOpen($object), 'no read rule');
		$this->assertTrue($this->newHandler(['block' => ['read' => ['authenticated']]])->readsAreOpen($object), 'every signed-in user');
		$this->assertFalse($this->newHandler(['block' => ['read' => ['editors']]])->readsAreOpen($object), 'a named group');
		$this->assertFalse($this->newHandler(['block' => ['read' => ['@creator']]])->readsAreOpen($object), 'owner only');
		$this->assertFalse($this->newHandler(['broken registers' => true])->readsAreOpen($object), 'unresolvable stays closed');

		$noSchema = $this->bulkObject('r', ['owner' => 'carol', 'schema' => null]);
		$this->assertFalse($this->newHandler(['block' => ['update' => ['editors']]])->readsAreOpen($noSchema), 'no schema');
	}//end testReadsAreOpenOnlyForAnUnrestrictedSchema()

	/**
	 * Every case.
	 *
	 * @return array<string, mixed>
	 */
	private function record(): array {
		$recording = [];
		foreach (self::blocks() as $name => $block) {
			foreach ($this->recordDecisions($block) as $case => $hash) {
				$recording["decide|$name|$case"] = $hash;
			}
		}

		foreach (['frame' => $this->recordFrames(), 'bulk' => $this->recordBulk(), 'readers' => $this->recordReaders()] as $kind => $cases) {
			foreach ($cases as $case => $answer) {
				$recording["$kind|$case"] = $answer;
			}
		}

		return $recording;
	}//end record()

	public function testEveryFlowRunsAsRecorded(): void {
		$recording = $this->record();
		if (getenv('RECORD_GOLDEN') === 'decision-flow') {
			file_put_contents(self::GOLDEN, json_encode($recording, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
		}

		$golden = json_decode((string) file_get_contents(self::GOLDEN), true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame($golden, $recording);
	}//end testEveryFlowRunsAsRecorded()
}//end class
