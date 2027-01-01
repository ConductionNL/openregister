<?php

/**
 * OpenRegister - a record changes hands, and it is recorded and announced
 *
 * Six properties are pinned here, each one a way the capability can look present
 * and be absent:
 *
 *  - a takeover is refused when the rules refuse the edit, AND NOTHING IS WRITTEN;
 *  - a takeover writes the owner, one typed audit entry, and one notification;
 *  - the audit entry names both the previous and the new owner;
 *  - only an administrator may assign a record to somebody else;
 *  - a bulk reassignment writes one entry PER RECORD, and one failure does not
 *    lose the rest;
 *  - the change carries to a child that shared the owner, and not to one that
 *    did not.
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

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnershipReassignment;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\ClaimReach;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\PartialObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rbac\ObjectAuthorizationWriter;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipService;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\ObjectOwnerWriter;
use OCA\OpenRegister\Service\Rbac\OwnerAssignment;
use OCA\OpenRegister\Service\Rbac\AuthorizationAssignment;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipWriters;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCA\OpenRegister\Tests\Support\AuditChangeCalls;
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
 * Checked, recorded, announced handovers.
 */
class ObjectOwnershipServiceTest extends TestCase {

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * The users.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager $userManager;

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
	 * The owner column.
	 *
	 * @var ObjectOwnerWriter&MockObject
	 */
	private ObjectOwnerWriter $ownerWriter;

	/**
	 * The authorization block.
	 *
	 * @var ObjectAuthorizationWriter&MockObject
	 */
	private ObjectAuthorizationWriter $authorizationWriter;

	/**
	 * The trail.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $auditTrailMapper;

	/**
	 * The storage.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $magicMapper;

	/**
	 * The notifications.
	 *
	 * @var INotificationManager&MockObject
	 */
	private INotificationManager $notificationManager;

	/**
	 * The register resolver.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * The schema resolver.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * System under test.
	 *
	 * @var ObjectOwnershipService
	 */
	private ObjectOwnershipService $service;

	/**
	 * Wire the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->ownerWriter = $this->createMock(ObjectOwnerWriter::class);
		$this->authorizationWriter = $this->createMock(ObjectAuthorizationWriter::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->notificationManager = $this->createMock(INotificationManager::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$this->userManager->method('userExists')->willReturn(true);

		$this->service = new ObjectOwnershipService(
			guards: new OwnershipGuards(
				userSession: $this->userSession,
				grantManage: new GrantManageGuard(new ObjectScopeResolver(), $this->createMock(OrganisationSpecialRights::class)),
				permissions: $this->permissions
			),
			sources: new OwnershipSources(directory: new PrincipalDirectory(userManager: $this->userManager, groupManager: $this->groupManager), lookup: new ObjectLookup(magicMapper: $this->magicMapper, registerMapper: $this->registerMapper, schemaMapper: $this->schemaMapper)),
			writers: new OwnershipWriters(
				ownerWriter: $this->ownerWriter,
				authorizationWriter: $this->authorizationWriter,
				auditTrailMapper: $this->auditTrailMapper,
				notificationManager: $this->notificationManager
			),
			log: new OwnershipLog(logger: $this->createMock(LoggerInterface::class))
		);
	}//end setUp()

	/**
	 * Sign a caller in, with their groups.
	 *
	 * @param string|null $uid The caller, or null for anonymous.
	 * @param string[] $groups Their groups.
	 * @param bool|null $administrator Nextcloud's admin verdict; null answers as inside allowed_admin_ranges.
	 *
	 * @return void
	 */
	private function signIn(?string $uid, array $groups = [], ?bool $administrator = null): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn($groups);
		// Nextcloud's own administrator check, as it answers inside allowed_admin_ranges.
		$this->groupManager->method('isAdmin')->willReturn($administrator ?? in_array('admin', $groups, true));
	}//end signIn()

	/**
	 * One stored record.
	 *
	 * @param string $uuid Its uuid.
	 * @param string|null $owner Its owner.
	 *
	 * @return ObjectEntity The record.
	 */
	private function record(string $uuid, ?string $owner): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		$object->setRegister('1');
		$object->setSchema('1');
		$object->setName('Besluit over de Nieuwstraat');

		return $object;
	}//end record()

	/**
	 * Expect the notification manager to be usable.
	 *
	 * @return INotification&MockObject The notification the service will fill.
	 */
	private function expectNotification(): INotification {
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();
		$this->notificationManager->method('createNotification')->willReturn($notification);

		return $notification;
	}//end expectNotification()

	/**
	 * A colleague the rules admit takes the record over themselves.
	 *
	 * @return void
	 */
	public function testAColleagueTakesOverWithoutAnAdministrator(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$this->ownerWriter
			->expects($this->once())
			->method('writeOwner')
			->with($this->anything(), new OwnerAssignment('uuid-1', 'bob'));

		$outcome = $this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));

		$this->assertTrue($outcome['changed']);
		$this->assertSame('alice', $outcome['previousOwner']);
		$this->assertSame('bob', $outcome['newOwner']);
	}//end testAColleagueTakesOverWithoutAnAdministrator()

	/**
	 * The audit entry is its own typed action and names both owners.
	 *
	 * The diff is built from the two states, so the entry carries the previous
	 * owner and the new one without a second log having to be invented.
	 *
	 * @return void
	 */
	public function testTheHandoverIsRecordedAsItsOwnActionNamingBothOwners(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->expectNotification();

		$this->auditTrailMapper
			->expects($this->once())
			->method('recordChange')
			->with(AuditChangeCalls::matching([
				$this->callback(
					static function ($old) {
						return $old instanceof ObjectEntity && $old->getOwner() === 'alice';
					}
				),
				$this->callback(
					static function ($new) {
						return $new instanceof ObjectEntity && $new->getOwner() === 'bob';
					}
				),
				ObjectOwnershipService::AUDIT_ACTION
			]))
			->willReturn(new AuditTrail());

		$this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));
	}//end testTheHandoverIsRecordedAsItsOwnActionNamingBothOwners()

	/**
	 * The previous owner is told, and told who took it.
	 *
	 * GPP-Woo's own manual flags its silent handover as a problem. A record that
	 * leaves your hands without a word stops being anybody's responsibility.
	 *
	 * @return void
	 */
	public function testThePreviousOwnerIsTold(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$notification = $this->expectNotification();
		$notification->expects($this->once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with(
				ObjectOwnershipService::NOTIFICATION_SUBJECT,
				$this->callback(
					static function (array $parameters) {
						return $parameters['previousOwner'] === 'alice' && $parameters['newOwner'] === 'bob';
					}
				)
			)
			->willReturnSelf();

		$this->notificationManager->expects($this->once())->method('notify');

		$this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));
	}//end testThePreviousOwnerIsTold()

	/**
	 * A caller the rules refuse the edit cannot take the record, and NOTHING IS
	 * WRITTEN.
	 *
	 * The second half is the assertion that matters: a refusal that still wrote
	 * the owner would be a refusal in the response only.
	 *
	 * @return void
	 */
	public function testACallerWhoMayNotEditCannotTakeTheRecord(): void {
		$this->signIn('mallory', []);
		$this->permissions->method('hasPermission')->willReturn(false);

		$this->ownerWriter->expects($this->never())->method('writeOwner');
		$this->auditTrailMapper->expects($this->never())->method('recordChange');
		$this->notificationManager->expects($this->never())->method('notify');

		$this->expectException(NotAuthorizedException::class);
		$this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));
	}//end testACallerWhoMayNotEditCannotTakeTheRecord()

	/**
	 * An anonymous caller has no owner to derive, so there is nothing to take.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerCannotTakeTheRecord(): void {
		$this->signIn(null);

		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$this->expectException(NotAuthorizedException::class);
		$this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));
	}//end testAnAnonymousCallerCannotTakeTheRecord()

	/**
	 * Giving a record away is an administrator's action.
	 *
	 * An ordinary caller may TAKE a record and may not GIVE one: parking a record
	 * on a colleague's name makes them answerable for something they never saw.
	 *
	 * @return void
	 */
	public function testOnlyAnAdministratorMayAssignToSomebodyElse(): void {
		$this->signIn('bob', ['redactie']);

		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$this->expectException(NotAuthorizedException::class);
		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));
	}//end testOnlyAnAdministratorMayAssignToSomebodyElse()

	/**
	 * An `admin` group member Nextcloud does not count as an administrator (outside allowed_admin_ranges) may not give a record away.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function testAnAdminGroupMemberOutsideTheAllowedRangeMayNotAssign(): void {
		$this->signIn('root', ['admin'], false);

		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$this->expectException(NotAuthorizedException::class);
		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));
	}//end testAnAdminGroupMemberOutsideTheAllowedRangeMayNotAssign()

	/**
	 * A trusted system operation (an example-set install under occ, with no
	 * session user) may assign a record; the same call without the system
	 * scope is refused as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function testTheSystemScopeMayAssignWithoutASessionUser(): void {
		$this->signIn(null);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->ownerWriter->expects($this->once())->method('writeOwner')->with($this->anything(), new OwnerAssignment('uuid-1', 'carol'));

		$outcome = (new \OCA\OpenRegister\Service\SystemOperationContext())->run(
			fn () => $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', '__system__')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false))
		);
		$this->assertSame('carol', $outcome['newOwner']);

		$this->expectException(NotAuthorizedException::class);
		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-2', '__system__')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));
	}//end testTheSystemScopeMayAssignWithoutASessionUser()

	/**
	 * An administrator assigns a record to a named owner.
	 *
	 * @return void
	 */
	public function testAnAdministratorAssignsToANamedOwner(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$this->ownerWriter
			->expects($this->once())
			->method('writeOwner')
			->with($this->anything(), new OwnerAssignment('uuid-1', 'carol'));

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));

		$this->assertSame('carol', $outcome['newOwner']);
	}//end testAnAdministratorAssignsToANamedOwner()

	/**
	 * A bulk reassignment writes one audit entry per record.
	 *
	 * One entry for the batch cannot be found from any of the records it moved,
	 * which is the shape that makes a bulk action unauditable.
	 *
	 * @return void
	 */
	public function testABulkReassignmentRecordsEveryRecordSeparately(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();

		$this->magicMapper->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find) {
				$identifier = $find->identifier;
				return [
					'object' => $this->record((string)$identifier, 'alice'),
					'register' => new Register(),
					'schema' => new Schema(),
				];
			}
		);

		$this->auditTrailMapper
			->expects($this->exactly(3))
			->method('recordChange')
			->willReturn(new AuditTrail());

		$outcome = $this->service->reassign(
			identifiers: ['uuid-1', 'uuid-2', 'uuid-3'],
			reassignment: new OwnershipReassignment(newOwner: 'carol', cascade: false)
		);

		$this->assertCount(3, $outcome['transferred']);
		$this->assertSame([], $outcome['failed']);
	}//end testABulkReassignmentRecordsEveryRecordSeparately()

	/**
	 * One record that cannot be moved does not lose the rest.
	 *
	 * A bulk reassignment that stops halfway leaves an administrator with no way
	 * to know how far it got.
	 *
	 * @return void
	 */
	public function testOneFailureDoesNotLoseTheRestOfTheBatch(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$this->magicMapper->method('findAcross')->willReturnCallback(
			function (MagicIdentifierFind $find) {
				$identifier = $find->identifier;
				if ($identifier === 'gone') {
					throw new \RuntimeException('Object not found');
				}

				return [
					'object' => $this->record((string)$identifier, 'alice'),
					'register' => new Register(),
					'schema' => new Schema(),
				];
			}
		);

		$outcome = $this->service->reassign(
			identifiers: ['uuid-1', 'gone', 'uuid-2'],
			reassignment: new OwnershipReassignment(newOwner: 'carol', cascade: false)
		);

		$this->assertCount(2, $outcome['transferred']);
		$this->assertCount(1, $outcome['failed']);
		$this->assertSame('gone', $outcome['failed'][0]['identifier']);
	}//end testOneFailureDoesNotLoseTheRestOfTheBatch()

	/**
	 * The change carries to a child that shared the owner.
	 *
	 * @return void
	 */
	public function testTheChangeCarriesToAChildThatSharedTheOwner(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$child = $this->record('uuid-child', 'alice');
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($child) {
				if ($uuid === 'uuid-1') {
					return [$child];
				}

				return [];
			}
		);
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[$assignment->objectUuid] = $assignment->owner;
			}
		);

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertCount(1, $outcome['children']);
		$this->assertSame(['uuid-1' => 'carol', 'uuid-child' => 'carol'], $written);
	}//end testTheChangeCarriesToAChildThatSharedTheOwner()

	/**
	 * A claim cascade refuses the whole claim when the caller may not edit a child.
	 *
	 * @return void
	 */
	public function testAClaimCascadeIsRefusedWhenTheCallerMayNotEditAChild(): void {
		$this->signIn(uid: 'bob', groups: ['redactie']);
		$this->permissions->method('hasPermission')->willReturnCallback(
			static fn (
				Schema $schema,
				string $action,
				?string $userId = null,
				?string $objectOwner = null,
				bool $rbac = true,
				?ObjectEntity $object = null
			): bool => $object?->getUuid() !== 'uuid-grandchild'
		);
		$this->relatedFamily();

		$this->ownerWriter->expects($this->never())->method('writeOwner');
		$this->auditTrailMapper->expects($this->never())->method('createAuditTrail');
		$this->notificationManager->expects($this->never())->method('notify');

		$this->expectException(NotAuthorizedException::class);
		$this->service->claim(
			record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record(uuid: 'uuid-1', owner: 'alice')),
			reach: ClaimReach::Family
		);
	}//end testAClaimCascadeIsRefusedWhenTheCallerMayNotEditAChild()

	/**
	 * A claim cascade carries to every child the caller may edit.
	 *
	 * @return void
	 */
	public function testAClaimCascadeCarriesWhenTheCallerMayEditEveryChild(): void {
		$this->signIn(uid: 'bob', groups: ['redactie']);
		$this->expectNotification();
		$this->auditTrailMapper->method('createAuditTrail')->willReturn(new AuditTrail());
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->relatedFamily();

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[$assignment->objectUuid] = $assignment->owner;
			}
		);

		$this->service->claim(
			record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record(uuid: 'uuid-1', owner: 'alice')),
			reach: ClaimReach::Family
		);

		$this->assertSame(['uuid-1' => 'bob', 'uuid-child' => 'bob', 'uuid-grandchild' => 'bob'], $written);
	}//end testAClaimCascadeCarriesWhenTheCallerMayEditEveryChild()

	/**
	 * A parent with one child and one grandchild, all owned by alice.
	 *
	 * @return void
	 */
	private function relatedFamily(): void {
		$child = $this->record(uuid: 'uuid-child', owner: 'alice');
		$grandchild = $this->record(uuid: 'uuid-grandchild', owner: 'alice');
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($child, $grandchild): array {
				return match ($uuid) {
					'uuid-1' => [$child],
					'uuid-child' => [$grandchild],
					default => [],
				};
			}
		);
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());
	}//end relatedFamily()

	/**
	 * A child the relation lookup answers as a partial row is read whole, so the shared owner is seen.
	 *
	 * @return void
	 */
	public function testAPartialChildIsReadWholeBeforeTheOwnerIsCompared(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('createAuditTrail')->willReturn(new AuditTrail());

		$slim = new PartialObjectEntity();
		$slim->setUuid('uuid-child');
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($slim): array {
				if ($uuid === 'uuid-1') {
					return [$slim];
				}

				return [];
			}
		);
		$this->magicMapper->method('findAcross')->willReturnCallback(
			fn (MagicIdentifierFind $find): array => [
				'object' => $this->record((string)$find->identifier, 'alice'),
				'register' => new Register(),
				'schema' => new Schema(),
			]
		);
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[$assignment->objectUuid] = $assignment->owner;
			}
		);

		$this->service->assign(
			record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')),
			handover: new OwnershipHandover(newOwner: 'carol', cascade: true)
		);

		$this->assertSame(['uuid-1' => 'carol', 'uuid-child' => 'carol'], $written);
	}//end testAPartialChildIsReadWholeBeforeTheOwnerIsCompared()

	/**
	 * A partial child the caller cannot read whole is skipped.
	 *
	 * @return void
	 */
	public function testAPartialChildThatCannotBeReadIsSkipped(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('createAuditTrail')->willReturn(new AuditTrail());

		$slim = new PartialObjectEntity();
		$slim->setUuid('uuid-child');
		$slim->setOwner('alice');
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturn([$slim]);
		$this->magicMapper->method('findAcross')->willThrowException(new \RuntimeException('not readable'));

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[$assignment->objectUuid] = $assignment->owner;
			}
		);

		$this->service->assign(
			record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')),
			handover: new OwnershipHandover(newOwner: 'carol', cascade: true)
		);

		$this->assertSame(['uuid-1' => 'carol'], $written);
	}//end testAPartialChildThatCannotBeReadIsSkipped()

	/**
	 * A child somebody else owns is left alone.
	 *
	 * It is their record. A handover that took it would quietly move a record
	 * nobody asked about, which is the kind of blast radius that makes a cascade
	 * unusable.
	 *
	 * @return void
	 */
	public function testAChildOwnedBySomebodyElseIsLeftAlone(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturn(
			[$this->record('uuid-child', 'dave')]
		);
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[$assignment->objectUuid] = $assignment->owner;
			}
		);

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertSame([], $outcome['children']);
		$this->assertSame(['uuid-1' => 'carol'], $written);
	}//end testAChildOwnedBySomebodyElseIsLeftAlone()

	/**
	 * Children are left alone unless the cascade was asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md#requirement-an-owner-change-carries-to-child-records-req-own-006
	 */
	public function testTheCascadeIsOffUnlessAskedFor(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());

		$this->magicMapper->expects($this->never())->method('findByRelationUsingRelationsColumn');

		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));
	}//end testTheCascadeIsOffUnlessAskedFor()

	/**
	 * Taking a record you already own writes nothing.
	 *
	 * Not an error, and not a second audit entry or a second notification: a
	 * repeated call is reported as having changed nothing.
	 *
	 * @spec openspec/specs/object-ownership/spec.md#scenario-taking-a-record-you-already-own-changes-nothing
	 *
	 * @return void
	 */
	public function testTakingARecordYouAlreadyOwnWritesNothing(): void {
		$this->signIn('alice', ['redactie']);
		$this->permissions->method('hasPermission')->willReturn(true);

		$this->ownerWriter->expects($this->never())->method('writeOwner');
		$this->auditTrailMapper->expects($this->never())->method('recordChange');
		$this->notificationManager->expects($this->never())->method('notify');

		$outcome = $this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));

		$this->assertFalse($outcome['changed']);
	}//end testTakingARecordYouAlreadyOwnWritesNothing()

	/**
	 * A notification that could not be sent does not undo the transfer.
	 *
	 * The audit entry is the durable record and the notification is the
	 * courtesy. A handover that rolled back because a notification failed would
	 * make the courtesy load-bearing.
	 *
	 * @return void
	 */
	public function testANotificationFailureDoesNotUndoTheTransfer(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('hasPermission')->willReturn(true);
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->notificationManager->method('createNotification')->willThrowException(
			new \RuntimeException('the notification app is not enabled')
		);

		$this->ownerWriter->expects($this->once())->method('writeOwner');

		$outcome = $this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));

		$this->assertTrue($outcome['changed']);
	}//end testANotificationFailureDoesNotUndoTheTransfer()

	/**
	 * A previous owner who no longer exists is not notified.
	 *
	 * Reassigning a departed colleague's records is the main reason the bulk
	 * path exists, and their account is usually already gone.
	 *
	 * @return void
	 */
	public function testADepartedPreviousOwnerIsNotNotified(): void {
		$this->signIn('root', ['admin']);
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->userManager = $this->createMock(IUserManager::class);
		$this->userManager->method('userExists')->willReturnCallback(
			static fn (string $uid): bool => ($uid !== 'alice')
		);
		$service = new ObjectOwnershipService(
			guards: new OwnershipGuards(
				userSession: $this->userSession,
				grantManage: new GrantManageGuard(new ObjectScopeResolver(), $this->createMock(OrganisationSpecialRights::class)),
				permissions: $this->permissions
			),
			sources: new OwnershipSources(directory: new PrincipalDirectory(userManager: $this->userManager, groupManager: $this->groupManager), lookup: new ObjectLookup(magicMapper: $this->magicMapper, registerMapper: $this->registerMapper, schemaMapper: $this->schemaMapper)),
			writers: new OwnershipWriters(
				ownerWriter: $this->ownerWriter,
				authorizationWriter: $this->authorizationWriter,
				auditTrailMapper: $this->auditTrailMapper,
				notificationManager: $this->notificationManager
			),
			log: new OwnershipLog(logger: $this->createMock(LoggerInterface::class))
		);

		$this->notificationManager->expects($this->never())->method('notify');

		$outcome = $service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));

		$this->assertTrue($outcome['changed']);
	}//end testADepartedPreviousOwnerIsNotNotified()

	/**
	 * A verdict that could not be reached is not a yes.
	 *
	 * @return void
	 */
	public function testAnUnreachableVerdictRefusesTheTakeover(): void {
		$this->signIn('bob', ['redactie']);
		$this->permissions->method('hasPermission')->willThrowException(
			new \RuntimeException('the schema could not be resolved')
		);

		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$this->expectException(NotAuthorizedException::class);
		$this->service->claim(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')));
	}//end testAnUnreachableVerdictRefusesTheTakeover()

	/**
	 * A cascade that cannot read the children leaves the parent transferred.
	 *
	 * @return void
	 */
	public function testAFailedChildLookupLeavesTheParentTransferred(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willThrowException(
			new \RuntimeException('no magic table for this register')
		);

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertTrue($outcome['changed']);
		$this->assertSame([], $outcome['children']);
	}//end testAFailedChildLookupLeavesTheParentTransferred()

	/**
	 * A child whose register cannot be resolved is skipped, not fatal.
	 *
	 * @return void
	 */
	public function testAnUnresolvableChildIsSkipped(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturn(
			[$this->record('uuid-child', 'alice')]
		);
		$this->registerMapper->method('find')->willThrowException(
			new \RuntimeException('register 1 does not exist')
		);

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertTrue($outcome['changed']);
		$this->assertSame([], $outcome['children']);
	}//end testAnUnresolvableChildIsSkipped()

	/**
	 * A cyclic relation graph terminates.
	 *
	 * The visited set stops a record being moved twice, and the depth cap stops
	 * a long chain being walked for minutes. Without either, a cycle in live
	 * relation data turns one handover into a scan of the register.
	 *
	 * @return void
	 */
	public function testACyclicRelationGraphTerminates(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$parent = $this->record('uuid-1', 'alice');
		$child = $this->record('uuid-2', 'alice');

		// Each points at the other, which is the cycle.
		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($parent, $child): array {
				if ($uuid === 'uuid-1') {
					return [$child];
				}

				return [$parent];
			}
		);

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[] = $assignment->objectUuid;
			}
		);

		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $parent), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertSame(['uuid-1', 'uuid-2'], $written);
	}//end testACyclicRelationGraphTerminates()

	/**
	 * A record with no uuid cannot change hands.
	 *
	 * The write is keyed on the uuid. Cast instead of refused, a null uuid
	 * becomes the empty string, and the update then addresses whatever rows carry
	 * an empty uuid rather than failing.
	 *
	 * @return void
	 */
	public function testARecordWithNoUuidCannotChangeHands(): void {
		$this->signIn('root', ['admin']);

		$object = new ObjectEntity();
		$object->setOwner('alice');

		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $object), handover: new OwnershipHandover(newOwner: 'carol', cascade: false));
	}//end testARecordWithNoUuidCannotChangeHands()

	/**
	 * The owner names the group that owns the record with them.
	 *
	 * The scope in the same block survives it: the block is read, one key is
	 * changed, and the block is written back.
	 *
	 * @return void
	 */
	public function testTheOwnerNamesTheOwningGroupWithoutLosingTheScope(): void {
		$this->signIn('alice', []);
		$this->groupManager->method('groupExists')->willReturn(true);

		$object = $this->record('uuid-1', 'alice');
		$object->setAuthorization(['scope' => 'private']);

		$this->authorizationWriter
			->expects($this->once())
			->method('writeAuthorizationBlock')
			->with(
				$this->anything(),
				new AuthorizationAssignment('uuid-1', ['scope' => 'private', 'ownerGroup' => 'redactie'])
			);

		$block = $this->service->setOwnerGroupFor(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $object), group: 'redactie');

		$this->assertSame('redactie', $block['ownerGroup']);
	}//end testTheOwnerNamesTheOwningGroupWithoutLosingTheScope()

	/**
	 * Somebody who neither owns nor administers cannot name the owning group.
	 *
	 * @return void
	 */
	public function testAStrangerCannotNameTheOwningGroup(): void {
		$this->signIn('mallory', []);

		$this->authorizationWriter->expects($this->never())->method('writeAuthorizationBlock');

		$this->expectException(NotAuthorizedException::class);
		$this->service->setOwnerGroupFor(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), group: 'redactie');
	}//end testAStrangerCannotNameTheOwningGroup()

	/**
	 * A group that does not exist is refused.
	 *
	 * A group id nobody answers to looks like shared ownership and reaches
	 * nobody.
	 *
	 * @return void
	 */
	public function testAnUnknownOwningGroupIsRefused(): void {
		$this->signIn('alice', []);
		$this->groupManager->method('groupExists')->willReturn(false);

		$this->authorizationWriter->expects($this->never())->method('writeAuthorizationBlock');

		$this->expectException(\InvalidArgumentException::class);
		$this->service->setOwnerGroupFor(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'alice')), group: 'nobody');
	}//end testAnUnknownOwningGroupIsRefused()

	/**
	 * A cascade down a long chain stops at the depth cap, and the outcome nests one level per generation.
	 *
	 * @return void
	 */
	public function testACascadeStopsAtTheDepthCapWithANestedOutcome(): void {
		$this->signIn('root', ['admin']);
		$this->expectNotification();
		$this->auditTrailMapper->method('recordChange')->willReturn(new AuditTrail());
		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$chain = [];
		for ($i = 0; $i < 8; $i++) {
			$chain['uuid-'.$i] = $this->record('uuid-'.$i, 'alice');
		}

		$this->magicMapper->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static function (string $uuid) use ($chain): array {
				$next = 'uuid-'.((int)substr($uuid, 5) + 1);
				return isset($chain[$next]) === true ? [$chain[$next]] : [];
			}
		);

		$written = [];
		$this->ownerWriter->method('writeOwner')->willReturnCallback(
			static function ($table, OwnerAssignment $assignment) use (&$written): void {
				$written[] = $assignment->objectUuid;
			}
		);

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $chain['uuid-0']), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertSame(['uuid-0', 'uuid-1', 'uuid-2', 'uuid-3', 'uuid-4', 'uuid-5'], $written);

		$expected = ['uuid' => 'uuid-5', 'previousOwner' => 'alice', 'newOwner' => 'carol', 'changed' => true, 'children' => []];
		for ($i = 4; $i >= 0; $i--) {
			$expected = [
				'uuid'          => 'uuid-'.$i,
				'previousOwner' => 'alice',
				'newOwner'      => 'carol',
				'changed'       => true,
				'children'      => [$expected],
			];
		}

		$this->assertSame($expected, $outcome);
	}//end testACascadeStopsAtTheDepthCapWithANestedOutcome()

	/**
	 * Taking a record you already own reports it unchanged with no children.
	 *
	 * @return void
	 */
	public function testAnUnchangedOutcomeHasItsFullShape(): void {
		$this->signIn('root', ['admin']);
		$this->ownerWriter->expects($this->never())->method('writeOwner');

		$outcome = $this->service->assign(record: new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->record('uuid-1', 'carol')), handover: new OwnershipHandover(newOwner: 'carol', cascade: true));

		$this->assertSame(
			['uuid' => 'uuid-1', 'previousOwner' => 'carol', 'newOwner' => 'carol', 'changed' => false, 'children' => []],
			$outcome
		);
	}//end testAnUnchangedOutcomeHasItsFullShape()

	/**
	 * Other apps call setOwnerGroup(register, schema, object, group) by class
	 * name, positionally and by name, and the register and schema reach the writer.
	 *
	 * @return void
	 */
	public function testTheRegisterSchemaOwnerGroupAnswersPositionallyAndByName(): void {
		$this->signIn('alice', []);
		$this->groupManager->method('groupExists')->willReturn(true);
		$register = new Register();
		$schema   = new Schema();

		$this->authorizationWriter
			->expects($this->exactly(2))
			->method('writeAuthorizationBlock')
			->with(
				$this->callback(static fn (RegisterSchema $table): bool => $table->register === $register && $table->schema === $schema),
				$this->callback(static fn (AuthorizationAssignment $assignment): bool => $assignment->objectUuid === 'uuid-1')
			);

		$this->assertSame('redactie', $this->service->setOwnerGroup($register, $schema, $this->record('uuid-1', 'alice'), 'redactie')['ownerGroup']);
		$named = $this->service->setOwnerGroup(register: $register, schema: $schema, object: $this->record('uuid-1', 'alice'), group: null);
		$this->assertArrayNotHasKey('ownerGroup', $named);
	}//end testTheRegisterSchemaOwnerGroupAnswersPositionallyAndByName()
}//end class
