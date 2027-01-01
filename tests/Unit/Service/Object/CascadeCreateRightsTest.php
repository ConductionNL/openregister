<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A cascade creates a nested object only when the caller may create objects in its schema.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\CascadeTarget;
use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeRun;
use OCA\OpenRegister\Service\Object\SaveObject\NestedObjectTarget;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;
use OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\SaveLookupsAccess;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\SaveObjectArgs;

/**
 * The acting user is `mallory`, a clerk. Only editors may create notes. `alice` is an editor:
 * the group lookup answers `editors` for her alone, so a check made for anybody but the
 * signed-in caller would pass where it must refuse.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\CascadingHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\CascadeSaves::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\CascadeCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\CascadeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectHandling::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ElevatedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedObjectTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EmptyValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionWriteElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
class CascadeCreateRightsTest extends TestCase {

	private const CREATED = '33333333-3333-3333-3333-333333333333';

	/**
	 * The nested saves that reached the save handler, by data.
	 *
	 * @var array<int, array>
	 */
	private array $saves = [];

	/**
	 * The `note` schema: editors create, everyone signed in reads.
	 *
	 * @return Schema
	 */
	private static function note(): Schema {
		$note = new Schema();
		$note->setId(2);
		$note->setUuid('note-schema');
		$note->setSlug('note');
		$note->setTitle('Note');
		$note->setProperties(['text' => ['type' => 'string']]);
		$note->setAuthorization(['create' => ['editors'], 'read' => ['authenticated']]);

		return $note;
	}//end note()

	/**
	 * A real permission handler for signed-in `mallory`, whose groups answer per user.
	 *
	 * @param array<string, list<string>> $groups The groups of each user id.
	 *
	 * @return PermissionHandler
	 */
	private function permissions(array $groups = ['mallory' => ['clerks'], 'alice' => ['editors']]): PermissionHandler {
		$users = [];
		foreach (array_keys($groups) as $uid) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$user->method('getDisplayName')->willReturn($uid);
			$users[$uid] = $user;
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($users['mallory']);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $users[$uid] ?? null);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturnCallback(
			static fn (IUser $user): array => $groups[$user->getUID()] ?? []
		);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => $default
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not available'));

		return \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$session,
			$userManager,
			$groupManager,
			$this->createMock(SchemaMapper::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			new NullLogger(),
			$container
		);
	}//end permissions()

	/**
	 * A save handler whose own nested save only records what it is asked to write.
	 *
	 * @param PermissionHandler    $permissions          The permission handler it asks.
	 * @param LoggerInterface|null $logger               The logger, a null logger when none.
	 * @param bool                 $shippedConfiguration Whether the mapper reads every target only as shipped configuration.
	 *
	 * @return SaveObject
	 */
	private function saveHandler(PermissionHandler $permissions, ?LoggerInterface $logger = null, bool $shippedConfiguration = false): SaveObject {
		$handler = $this->getMockBuilder(SaveObject::class)
			->disableOriginalConstructor()
			->onlyMethods(['saveObject'])
			->getMock();
		$handler->method('saveObject')->willReturnCallback(
			SaveObjectArgs::callback(callback: function ($register, $schema, array $data): ObjectEntity {
				if (($data['text'] ?? null) === 'boom') {
					throw new Exception('storage');
				}

				$this->saves[] = $data;
				$created = new ObjectEntity();
				$created->setUuid(self::CREATED);
				return $created;
			})
		);

		$reflection = new ReflectionClass(SaveObject::class);
		SaveLookupsAccess::set($handler, 'schemaReferenceCache', ['note' => '2']);
		SaveLookupsAccess::set($handler, 'schemaCache', ['2' => self::note()]);
		$reflection->getProperty('urlGenerator')->setValue($handler, $this->createMock(IURLGenerator::class));
		$reflection->getProperty('permissionHandler')->setValue($handler, $permissions);
		$reflection->getProperty('logger')->setValue($handler, $logger ?? new NullLogger());
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('readsOnlyAsShippedConfiguration')->willReturn($shippedConfiguration);
		$reflection->getProperty('objectEntityMapper')->setValue($handler, $mapper);

		return $handler;
	}//end saveHandler()

	/**
	 * Run one private SaveObject method on a parent `p-1` owned by `alice`.
	 *
	 * @param SaveObject $handler The save handler.
	 * @param string     $method  The method name.
	 * @param array      $args    The arguments after the parent.
	 *
	 * @return mixed What the method returns.
	 */
	private static function onParent(SaveObject $handler, string $method, array $args): mixed {
		$parent = new ObjectEntity();
		$parent->setUuid('p-1');
		$parent->setRegister('10');
		$parent->setOwner('alice');

		$run = new CascadeRun();
		$run->parent = $parent;
		$run->data = ($args[1] ?? []);
		$run->stored = ($args[2] ?? []);
		$call = match ($method) {
			'cascadeObjects' => [$run, $args[0]],
			default => [new NestedObjectTarget(parent: $parent, definition: $args[0]), $args[1]],
		};

		return (new ReflectionClass(SaveObject::class))->getMethod($method)->invoke($handler, ...$call);
	}//end onParent()

	/**
	 * Cascade one nested note through SaveObject::cascadeSingleObject.
	 *
	 * @param SaveObject $handler The save handler.
	 *
	 * @return string|null The created uuid.
	 */
	private static function cascadeNote(SaveObject $handler): ?string {
		return self::onParent(
			handler: $handler,
			method: 'cascadeSingleObject',
			args: [['$ref' => 'note', 'inversedBy' => 'incident'], ['text' => 'new', '@self' => ['owner' => 'alice']]]
		);
	}//end cascadeNote()

	/**
	 * A stored note owned by `alice` whose schema lets only editors update.
	 *
	 * @param SaveObject $handler The save handler, whose schema cache receives that schema.
	 *
	 * @return ObjectEntity
	 */
	private static function guardedTarget(SaveObject $handler): ObjectEntity {
		$guarded = self::note();
		$guarded->setAuthorization(['update' => ['editors'], 'read' => ['authenticated']]);
		SaveLookupsAccess::set($handler, 'schemaCache', ['2' => $guarded]);

		$target = new ObjectEntity();
		$target->setUuid('t-1');
		$target->setRegister('10');
		$target->setSchema('2');
		$target->setOwner('alice');

		return $target;
	}//end guardedTarget()

	public function testARelatedObjectTheCallerMayNotUpdateIsRefused(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());

		$this->expectException(NotAuthorizedException::class);
		$handler->assertMayUpdateRelated(target: self::guardedTarget(handler: $handler));
	}

	public function testARelatedObjectTheCallerMayUpdatePasses(): void {
		$handler = $this->saveHandler(permissions: $this->permissions(groups: ['mallory' => ['editors'], 'alice' => ['clerks']]));

		$handler->assertMayUpdateRelated(target: self::guardedTarget(handler: $handler));
		$this->addToAssertionCount(1);
	}

	public function testAShippedConfigurationRowReadFromAnotherOrganisationIsNotWrittenBack(): void {
		$handler = $this->saveHandler(
			permissions: $this->permissions(groups: ['mallory' => ['editors'], 'alice' => ['clerks']]),
			shippedConfiguration: true
		);

		$this->expectException(NotAuthorizedException::class);
		$handler->assertMayUpdateRelated(target: self::guardedTarget(handler: $handler));
	}

	public function testAnEnclosingSaveWithRbacOffWritesBackIntoShippedConfiguration(): void {
		$handler = $this->saveHandler(permissions: $this->permissions(), shippedConfiguration: true);
		$handler->enterCascadeScope(_rbac: false);

		$handler->assertMayUpdateRelated(target: self::guardedTarget(handler: $handler));
		$this->addToAssertionCount(1);
	}

	public function testAnEnclosingSaveWithRbacOffSkipsTheRelatedUpdateCheck(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());
		$handler->enterCascadeScope(_rbac: false);

		$handler->assertMayUpdateRelated(target: self::guardedTarget(handler: $handler));
		$this->addToAssertionCount(1);
	}

	public function testANestedObjectTheCallerMayNotCreateIsRefused(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());

		try {
			self::cascadeNote(handler: $handler);
			$this->fail('A clerk created a note through a cascade.');
		} catch (NotAuthorizedException $e) {
			$this->assertStringContainsString("'mallory'", $e->getMessage());
			$this->assertStringContainsString("'create'", $e->getMessage());
		}

		$this->assertSame([], $this->saves);
	}

	public function testANestedObjectTheCallerMayCreateIsCreated(): void {
		$handler = $this->saveHandler(permissions: $this->permissions(groups: ['mallory' => ['editors'], 'alice' => ['clerks']]));

		$this->assertSame(self::CREATED, self::cascadeNote(handler: $handler));
		$this->assertCount(1, $this->saves);
	}

	public function testAnEnclosingSaveWithRbacOffSkipsTheCheck(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());
		$handler->enterCascadeScope(_rbac: false);

		$this->assertSame(self::CREATED, self::cascadeNote(handler: $handler));
	}

	public function testANestedSaveWithRbacOnInsideASaveWithRbacOffSkipsTheCheck(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());
		$handler->enterCascadeScope(_rbac: false);
		$handler->enterCascadeScope(_rbac: true);

		$this->assertSame(self::CREATED, self::cascadeNote(handler: $handler));
	}

	public function testAScopeWithRbacOnStillChecks(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());
		$handler->enterCascadeScope(_rbac: true);

		$this->expectException(NotAuthorizedException::class);
		self::cascadeNote(handler: $handler);
	}

	public function testALeftScopeNoLongerSkipsTheCheck(): void {
		$handler = $this->saveHandler(permissions: $this->permissions());
		$handler->enterCascadeScope(_rbac: true);
		$handler->enterCascadeScope(_rbac: false);
		$handler->leaveCascadeScope();

		$this->expectException(NotAuthorizedException::class);
		self::cascadeNote(handler: $handler);
	}

	public function testTheRefusalOfAnInlineObjectPropertyRefusesTheParent(): void {
		$parentSchema = new Schema();
		$parentSchema->setId(1);
		$parentSchema->setProperties(['note' => ['type' => 'object', '$ref' => 'note', 'inversedBy' => 'incident']]);

		$this->expectException(NotAuthorizedException::class);
		self::onParent(
			handler: $this->saveHandler(permissions: $this->permissions()),
			method: 'cascadeObjects',
			args: [$parentSchema, ['note' => ['text' => 'new']], []]
		);
	}

	public function testTheRefusalOfAnInlineObjectInAListRefusesTheParent(): void {
		$parentSchema = new Schema();
		$parentSchema->setId(1);
		$parentSchema->setProperties(['notes' => ['type' => 'array', 'items' => ['$ref' => 'note', 'inversedBy' => 'incident']]]);

		$this->expectException(NotAuthorizedException::class);
		self::onParent(
			handler: $this->saveHandler(permissions: $this->permissions()),
			method: 'cascadeObjects',
			args: [$parentSchema, ['notes' => [['text' => 'new']]], []]
		);
	}

	public function testAnotherFailureOfAnInlineObjectStillLeavesTheParentAsSent(): void {
		$parentSchema = new Schema();
		$parentSchema->setId(1);
		$parentSchema->setProperties(['note' => ['type' => 'object', '$ref' => 'note', 'inversedBy' => 'incident']]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Cascade of an object property failed'),
			$this->callback(static fn (array $context): bool => $context['property'] === 'note' && $context['exception'] === 'storage')
		);
		$handler = $this->saveHandler(permissions: $this->permissions(groups: ['mallory' => ['editors'], 'alice' => ['clerks']]), logger: $logger);

		$data = self::onParent(handler: $handler, method: 'cascadeObjects', args: [$parentSchema, ['note' => ['text' => 'boom']], []]);

		$this->assertSame(['note' => ['text' => 'boom']], $data);
	}

	/**
	 * A cascading handler over `note`, whose save handler refuses or records.
	 *
	 * @param Exception|null $refusal What the create check throws, null to allow.
	 * @param Exception|null $failure What the save throws, null to succeed.
	 *
	 * @return CascadingHandler
	 */
	private function cascadingHandler(?Exception $refusal, ?Exception $failure = null): CascadingHandler {
		$note = self::note();
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findAll')->willReturn([$note]);

		$save = $this->createMock(SaveObject::class);
		$check = $save->expects($this->once())->method('assertMayCascadeCreate')->with($note);
		if ($refusal !== null) {
			$check->willThrowException($refusal);
		}

		$save->method('saveObject')->willReturnCallback(
			SaveObjectArgs::callback(callback: function ($register, $schema, array $data) use ($failure): ObjectEntity {
				if ($failure !== null) {
					throw $failure;
				}

				$this->saves[] = $data;
				$created = new ObjectEntity();
				$created->setUuid(self::CREATED);
				return $created;
			})
		);

		return new CascadingHandler(
			saveHandler: $save,
			schemaMapper: $schemas,
			utilityHandler: $this->createMock(UtilityHandler::class),
			logger: new NullLogger()
		);
	}//end cascadingHandler()

	/**
	 * Create one nested note through CascadingHandler::createRelatedObject.
	 *
	 * @param CascadingHandler $handler The cascading handler.
	 *
	 * @return string|null The created uuid.
	 */
	private static function relatedNote(CascadingHandler $handler): ?string {
		return $handler->createRelatedObject(objectData: ['text' => 'new'], target: (new CascadeTarget(parentUuid: 'p-1', register: 10))->with(definition: ['$ref' => '#/components/schemas/note', 'inversedBy' => 'incident']));
	}//end relatedNote()

	public function testThePreValidationCascadeRefusesWhatTheCallerMayNotCreate(): void {
		$handler = $this->cascadingHandler(refusal: new NotAuthorizedException(message: 'no'));

		try {
			self::relatedNote(handler: $handler);
			$this->fail('The refusal was swallowed.');
		} catch (NotAuthorizedException $e) {
			$this->assertSame('no', $e->getMessage());
		}

		$this->assertSame([], $this->saves);
	}

	public function testThePreValidationCascadeCreatesWhatTheCallerMayCreate(): void {
		$this->assertSame(self::CREATED, self::relatedNote(handler: $this->cascadingHandler(refusal: null)));
		$this->assertSame([['text' => 'new', 'incident' => 'p-1']], $this->saves);
	}

	public function testThePreValidationCascadeFindsTheSchemaInAnyCase(): void {
		$created = $this->cascadingHandler(refusal: null)->createRelatedObject(objectData: ['text' => 'new'], target: (new CascadeTarget(parentUuid: 'p-1', register: 10))->with(definition: ['$ref' => '#/components/schemas/NOTE', 'inversedBy' => 'incident']));

		$this->assertSame(self::CREATED, $created);
	}

	public function testAnotherFailureInThePreValidationCascadeStillAnswersNull(): void {
		$handler = $this->cascadingHandler(refusal: null, failure: new Exception('storage'));

		$this->assertNull(self::relatedNote(handler: $handler));
	}
}//end class
