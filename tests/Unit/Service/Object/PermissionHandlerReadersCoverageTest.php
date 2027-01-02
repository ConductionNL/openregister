<?php

/**
 * PermissionHandler's reader list: closed-by-default reads, a schema that cannot be read,
 * a group that is gone and a register cascade that cannot be resolved.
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
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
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

#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AuthorizationBlock::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDenyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionDerivedGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionScopeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Permission\PermissionPartyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionWriteElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\NarrowedAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\TokenGrantNarrower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PartyRoleSlots::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkCaller::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DenialQuestion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantConstraints::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ObjectScopeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RoleBlockExpander::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UndecidablePosture::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\GroupRuleEntries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class PermissionHandlerReadersCoverageTest extends TestCase {

	/**
	 * A handler whose one schema carries $block.
	 *
	 * @param array|null           $block       The schema's authorization block.
	 * @param array<string, mixed> $world       closedReads, schemaDown, brokenRegisters.
	 * @param LoggerInterface|null $logger      The logger.
	 *
	 * @return PermissionHandler
	 */
	private function handler(?array $block, array $world = [], ?LoggerInterface $logger = null): PermissionHandler {
		$alice = $this->createStub(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$editors = $this->createStub(IGroup::class);
		$editors->method('getUsers')->willReturn([$alice]);
		$groups = $this->createStub(IGroupManager::class);
		$groups->method('get')->willReturnCallback(static fn (string $gid): ?IGroup => ($gid === 'editors' ? $editors : null));

		$schemas = $this->createStub(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function ($id) use ($block, $world): Schema {
				if (($world['schemaDown'] ?? false) === true) {
					throw new RuntimeException('schema store down');
				}

				if ((string) $id === '404') {
					throw new DoesNotExistException('gone');
				}

				$schema = new Schema();
				$schema->setId((int) $id);
				$schema->setAuthorization($block);
				return $schema;
			}
		);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default = false): bool => (($world['closedReads'] ?? false) === true && str_contains($key, 'closed')) || $default
		);
		$appConfig->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);

		$registers = $this->createStub(RegisterMapper::class);
		if (($world['brokenRegisters'] ?? false) === true) {
			$registers->method('getFirstRegisterWithSchema')->willReturn(7);
			$registers->method('find')->willThrowException(new RuntimeException('register store down'));
		}

		if (($world['registerFlaky'] ?? false) === true) {
			$register = new \OCA\OpenRegister\Db\Register();
			$register->setId(7);
			$registers->method('getFirstRegisterWithSchema')->willReturn(7);
			$registers->method('find')->willReturnOnConsecutiveCalls($register, $this->throwException(new RuntimeException('register store down')));
		}

		$organisations = $this->createStub(OrganisationService::class);
		$container     = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match (true) {
				$id === RegisterMapperInterface::class => $registers,
				$id === \OCA\OpenRegister\Service\Rbac\ObjectGrantResolver::class && isset($world['grants']) === true => $world['grants'],
				default => $organisations,
			}
		);

		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn(($world['session'] ?? null) === 'alice' ? $alice : null);
		$groups->method('getUserGroupIds')->willReturn(['editors']);
		$mapper = $this->createStub(MagicMapper::class);
		$mapper->method('findMultipleAcrossAllMagicTables')->willReturn(($world['objects'] ?? []));

		return PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $this->createStub(IUserManager::class),
			groupManager: $groups,
			schemaMapper: $schemas,
			objectEntityMapper: $mapper,
			conditionMatcher: $this->createStub(ConditionMatcher::class),
			appConfig: $appConfig,
			logger: ($logger ?? $this->createStub(LoggerInterface::class)),
			container: $container
		);
	}//end handler()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('r-1');
		$object->setSchema('5');
		$object->setOwner('carol');
		return $object;
	}//end object()

	public function testClosedByDefaultReadsTargetTheOwnerAloneAndAreNotOpen(): void {
		$this->assertSame(['carol'], $this->handler(null, ['closedReads' => true])->getReadableByUsers($this->object()));
		$this->assertFalse($this->handler(null, ['closedReads' => true])->readsAreOpen($this->object()));
		$this->assertSame([], $this->handler(null)->getReadableByUsers($this->object()), 'control: without the setting no rules is a broadcast');
		$this->assertTrue($this->handler(null)->readsAreOpen($this->object()));
	}//end testClosedByDefaultReadsTargetTheOwnerAloneAndAreNotOpen()

	public function testASchemaThatCannotBeReadGivesNoTargetedListAndWarns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[PermissionHandler] getReadableByUsers: schema lookup failed',
			$this->callback(static fn (array $context): bool => $context['schemaId'] === '5' && $context['error'] === 'schema store down')
		);

		$this->assertSame([], $this->handler(['read' => ['editors']], ['schemaDown' => true], $logger)->getReadableByUsers($this->object()));
	}//end testASchemaThatCannotBeReadGivesNoTargetedListAndWarns()

	public function testAGroupThatIsGoneAddsNoReaders(): void {
		$this->assertSame(['alice', 'carol'], $this->handler(['read' => ['ghosts', 'editors']])->getReadableByUsers($this->object()));
	}//end testAGroupThatIsGoneAddsNoReaders()

	public function testAnUnresolvableCascadeTargetsNobodyAndLogsAnError(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$messages = [];
		$logger->method('error')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame([], $this->handler(null, ['brokenRegisters' => true], $logger)->getReadableByUsers($this->object()));
		$this->assertContains('[PermissionHandler] Authorization unresolvable; no readable users resolved (fail-closed)', $messages);
	}//end testAnUnresolvableCascadeTargetsNobodyAndLogsAnError()

	public function testABulkDeleteKeepsAnObjectWithoutSchemaAndDropsOneWhoseSchemaIsGone(): void {
		$noSchema = new ObjectEntity();
		$noSchema->setUuid('loose');
		$gone = new ObjectEntity();
		$gone->setUuid('orphan');
		$gone->setSchema('404');

		$handler = $this->handler(['delete' => ['editors']], ['session' => 'alice', 'objects' => [$noSchema, $gone]]);

		$this->assertSame(['loose'], $handler->filterUuidsForPermissions(uuids: ['loose', 'orphan'], _rbac: true, _multitenancy: false));
	}//end testABulkDeleteKeepsAnObjectWithoutSchemaAndDropsOneWhoseSchemaIsGone()

	public function testRoleDefinitionsOfARegisterThatCannotBeReadAreNone(): void {
		$messages = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});
		$schema = new Schema();
		$schema->setId(5);
		$schema->setAuthorization(['read' => ['editors'], 'roles' => ['reviewer' => ['alice']]]);

		$resolved = $this->handler(null, ['registerFlaky' => true], $logger)->resolveAuthorization($schema);

		$this->assertSame(['editors'], $resolved['read']);
		$this->assertContains('[PermissionHandler] Failed to resolve register authorization; denying access (fail-closed)', $messages);
	}//end testRoleDefinitionsOfARegisterThatCannotBeReadAreNone()

	public function testAReadOfAnObjectWithoutAGrantResolverIsRefusedByTheRules(): void {
		$object = $this->object();
		$object->setOwner('carol');

		$allowed = $this->handler(['read' => ['managers']])->hasPermission(
			ask: (new \OCA\OpenRegister\Service\Object\PermissionAsk(schema: $this->schemaWith(['read' => ['managers']]), action: 'read'))
				->askedBy(userId: 'alice', objectOwner: 'carol')
				->about(object: $object, register: null)
		);

		$this->assertFalse($allowed);
	}//end testAReadOfAnObjectWithoutAGrantResolverIsRefusedByTheRules()

	public function testAReadGrantFromTheContainersResolverAdmitsTheCaller(): void {
		$object = $this->object();
		$grants = $this->createMock(\OCA\OpenRegister\Service\Rbac\ObjectGrantResolver::class);
		$grants->expects($this->atLeastOnce())->method('isGranted')
			->with($this->callback(static fn ($lookup): bool => $lookup->objectUuid === 'r-1'), 'read')
			->willReturn(true);

		$allowed = $this->handler(['read' => ['managers']], ['grants' => $grants])->hasPermission(
			ask: (new \OCA\OpenRegister\Service\Object\PermissionAsk(schema: $this->schemaWith(['read' => ['managers']]), action: 'read'))
				->askedBy(userId: 'alice', objectOwner: 'carol')
				->about(object: $object, register: null)
		);

		$this->assertTrue($allowed);
	}//end testAReadGrantFromTheContainersResolverAdmitsTheCaller()

	private function schemaWith(array $block): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setAuthorization($block);
		return $schema;
	}//end schemaWith()
}//end class
