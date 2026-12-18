<?php

/**
 * OpenRegister - what the ownership service logs when it carries on past a failure
 *
 * Two failures are absorbed rather than thrown: a child that cannot be carried
 * along in a cascade, and a permission verdict on `assign` that cannot be
 * reached. Both must still leave a warning naming what failed, and the second
 * must fail closed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\ObjectOwnerWriter;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipWriters;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Absorbed failures leave a warning.
 */
class ObjectOwnershipWarningsTest extends TestCase {

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The groups.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager $groupManager;

	/**
	 * The rules.
	 *
	 * @var PermissionHandler&MockObject
	 */
	private PermissionHandler $permissions;

	/**
	 * The storage.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $magicMapper;

	/**
	 * The register resolver.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * The notifications.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager $notificationManager;

	/**
	 * The trail.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $auditTrailMapper;

	/**
	 * Every warning logged, as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * System under test.
	 *
	 * @var ObjectOwnershipService
	 */
	private ObjectOwnershipService $service;

	/**
	 * Wire the collaborators, capturing the warnings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->userSession         = $this->createMock(IUserSession::class);
		$this->groupManager        = $this->createMock(IGroupManager::class);
		$this->permissions         = $this->createMock(PermissionHandler::class);
		$this->magicMapper         = $this->createMock(MagicMapper::class);
		$this->registerMapper      = $this->createMock(RegisterMapper::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->auditTrailMapper    = $this->createMock(AuditTrailMapper::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->warnings[] = [(string)$message, $context];
			}
		);

		$this->service = new ObjectOwnershipService(
			guards: new OwnershipGuards(
				userSession: $this->userSession,
				grantManage: new GrantManageGuard(new ObjectScopeResolver(), $this->createMock(OrganisationSpecialRights::class)),
				permissions: $this->permissions
			),
			sources: new OwnershipSources(
				directory: new PrincipalDirectory(userManager: $userManager, groupManager: $this->groupManager),
				lookup: new ObjectLookup(magicMapper: $this->magicMapper, registerMapper: $this->registerMapper, schemaMapper: $this->createMock(SchemaMapper::class))
			),
			writers: new OwnershipWriters(
				ownerWriter: $this->createMock(ObjectOwnerWriter::class),
				authorizationWriter: $this->createMock(ObjectAuthorizationWriter::class),
				auditTrailMapper: $this->auditTrailMapper,
				notificationManager: $this->notificationManager
			),
			log: new OwnershipLog(logger: $logger)
		);
	}//end setUp()

	/**
	 * Sign a caller in.
	 *
	 * @param string   $uid    The caller.
	 * @param string[] $groups Their groups.
	 *
	 * @return void
	 */
	private function signIn(string $uid, array $groups): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn($groups);
		$this->groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
	}//end signIn()

	/**
	 * One stored record.
	 *
	 * @param string $uuid  Its uuid.
	 * @param string $owner Its owner.
	 *
	 * @return ObjectEntity The record.
	 */
	private function record(string $uuid, string $owner): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		$object->setRegister('1');
		$object->setSchema('1');

		return $object;
	}//end record()

	/**
	 * The warnings logged with a given message.
	 *
	 * @param string $message The message.
	 *
	 * @return array<int, array<string, mixed>> Their contexts.
	 */
	private function contextsOf(string $message): array {
		return array_values(
			array_map(
				static fn (array $warning): array => $warning[1],
				array_filter($this->warnings, static fn (array $warning): bool => $warning[0] === $message)
			)
		);
	}//end contextsOf()

	/**
	 * A child that cannot be carried along is logged with its uuid, the error and this file.
	 *
	 * @return void
	 */
	public function testAChildThatCannotBeCarriedIsLoggedAndSkipped(): void {
		$this->signIn('root', ['admin']);
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setUser', 'setDateTime', 'setObject', 'setSubject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$this->notificationManager->method('createNotification')->willReturn($notification);
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			fn (string $uuid): array => $uuid === 'uuid-1' ? [$this->record('uuid-child', 'alice')] : []
		);
		$this->registerMapper->method('find')->willThrowException(new \RuntimeException('register 1 does not exist'));

		$outcome = $this->service->assign(
			record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')),
			handover: new OwnershipHandover(newOwner: 'carol', cascade: true)
		);

		$this->assertTrue($outcome['changed']);
		$this->assertSame([], $outcome['children']);
		$contexts = $this->contextsOf('[ObjectOwnershipService] Could not carry a handover to a child record');
		$this->assertCount(1, $contexts);
		$this->assertSame('uuid-child', $contexts[0]['uuid']);
		$this->assertSame('register 1 does not exist', $contexts[0]['error']);
		$this->assertStringEndsWith('ObjectOwnershipService.php', $contexts[0]['file']);
		$this->assertIsInt($contexts[0]['line']);
	}//end testAChildThatCannotBeCarriedIsLoggedAndSkipped()

	/**
	 * An `assign` verdict that cannot be reached refuses the assignment and is logged.
	 *
	 * @return void
	 */
	public function testAnUnreachableAssignVerdictFailsClosedAndIsLogged(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('resolveAuthorization')->willReturn(['assign' => ['redactie']]);
		$this->permissions->method('hasPermission')->willThrowException(new \RuntimeException('the schema could not be resolved'));

		try {
			$this->service->assign(
				record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')),
				handover: new OwnershipHandover(newOwner: 'carol', cascade: false)
			);
			$this->fail('An unreachable verdict must refuse the assignment');
		} catch (NotAuthorizedException $e) {
			$this->assertNotSame('', $e->getMessage());
		}

		$contexts = $this->contextsOf('[ObjectOwnershipService] Could not decide whether the caller may assign; refusing');
		$this->assertCount(1, $contexts);
		$this->assertSame('the schema could not be resolved', $contexts[0]['error']);
		$this->assertStringEndsWith('ObjectOwnershipService.php', $contexts[0]['file']);
	}//end testAnUnreachableAssignVerdictFailsClosedAndIsLogged()
}//end class
