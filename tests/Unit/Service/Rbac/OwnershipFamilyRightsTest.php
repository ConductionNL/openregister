<?php

/**
 * OwnershipFamilyRights: a handover with related records needs the right on every one of them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the ownership family rights check.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantManageGuard;
use OCA\OpenRegister\Service\Rbac\ObjectLookup;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipChildReader;
use OCA\OpenRegister\Service\Rbac\OwnershipFamilyRights;
use OCA\OpenRegister\Service\Rbac\OwnershipGuards;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use OCA\OpenRegister\Service\Rbac\OwnershipSources;
use OCA\OpenRegister\Service\Rbac\OwnershipVerdicts;
use OCA\OpenRegister\Service\Rbac\PrincipalDirectory;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Runs the check over a real child reader and real verdicts, with the mappers and
 * the permission rules mocked, so each refusal is traced to the child that lacks the right.
 */
class OwnershipFamilyRightsTest extends TestCase {

	private MagicMapperInterface&MockObject $magic;

	private SchemaMapperInterface&MockObject $schemas;

	private PermissionHandlerInterface&MockObject $permissions;

	private OwnershipFamilyRights $rights;

	/**
	 * The uuids of the children the permission rules refuse.
	 *
	 * @var array<int, string>
	 */
	private array $refused = [];

	/**
	 * The actions the permission rules were asked about, per child uuid.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	protected function setUp(): void {
		$this->magic       = $this->createMock(MagicMapperInterface::class);
		$this->schemas     = $this->createMock(SchemaMapperInterface::class);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('resolveAuthorization')->willReturn(['assign' => ['editors']]);
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask): bool {
				$uuid          = (string)$ask->object?->getUuid();
				$this->asked[] = $uuid . ':' . $ask->action;
				return in_array($uuid, $this->refused, true) === false;
			}
		);

		$log          = new OwnershipLog(logger: $this->createMock(LoggerInterface::class));
		$this->rights = new OwnershipFamilyRights(
			children: new OwnershipChildReader(
				sources: new OwnershipSources(
					directory: new PrincipalDirectory(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class)
					),
					lookup: new ObjectLookup(
						magicMapper: $this->magic,
						registerMapper: $this->createMock(RegisterMapperInterface::class),
						schemaMapper: $this->schemas
					)
				),
				log: $log
			),
			verdicts: new OwnershipVerdicts(
				guards: new OwnershipGuards(
					userSession: $this->createMock(IUserSession::class),
					grantManage: $this->createMock(GrantManageGuard::class),
					permissions: $this->permissions
				),
				log: $log
			)
		);
	}

	private function object(?string $uuid, ?string $owner='bob'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		$object->setSchema('5');
		return $object;
	}

	private function record(?string $uuid='root', ?string $owner='bob'): OwnedRecord {
		return new OwnedRecord(register: new Register(), schema: new Schema(), object: $this->object($uuid, $owner));
	}

	/**
	 * Let the root have the given same-owner children, and every child none.
	 *
	 * @param array<int, ObjectEntity> $children The root's children.
	 */
	private function children(array $children): void {
		$this->magic->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			static fn (string $uuid): array => ($uuid === 'root' ? $children : [])
		);
		$this->schemas->method('find')->willReturn(new Schema());
	}

	public function testARecordThatCannotSeedACascadeIsNotChecked(): void {
		$this->magic->expects($this->never())->method('findByRelationUsingRelationsColumn');

		$this->rights->require($this->record(owner: null), 'assign');
		$this->rights->require($this->record(uuid: null), 'take');

		$this->assertSame([], $this->asked);
	}

	public function testAssignPassesWhenTheCallerMayAssignEveryChild(): void {
		$this->children([$this->object('c1'), $this->object('c2')]);

		$this->rights->require($this->record(), 'assign');

		$this->assertSame(['c1:assign', 'c2:assign'], $this->asked);
	}

	public function testTakingOwnershipAsksForEditOnEveryChild(): void {
		$this->children([$this->object('c1'), $this->object('c2')]);

		$this->rights->require($this->record(), 'take');

		$this->assertSame(['c1:update', 'c2:update'], $this->asked);
	}

	public function testAssignIsRefusedWhenOneChildMayNotBeAssigned(): void {
		$this->children([$this->object('c1'), $this->object('c2')]);
		$this->refused = ['c2'];

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('Only somebody who may assign every related record can assign this record with its related records');

		$this->rights->require($this->record(), 'assign');
	}

	public function testTakingOwnershipIsRefusedWhenOneChildMayNotBeEdited(): void {
		$this->children([$this->object('c1')]);
		$this->refused = ['c1'];

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('Only somebody who may edit every related record can take ownership of this record with its related records');

		$this->rights->require($this->record(), 'take');
	}

	public function testAChildWhoseSchemaCannotBeReadIsRefused(): void {
		$this->magic->method('findByRelationUsingRelationsColumn')->willReturnCallback(
			fn (string $uuid): array => ($uuid === 'root' ? [$this->object('c1')] : [])
		);
		$this->schemas->method('find')->willThrowException(new RuntimeException('schema gone'));

		try {
			$this->rights->require($this->record(), 'take');
			$this->fail('A child without a readable schema must refuse the handover');
		} catch (NotAuthorizedException $e) {
			$this->assertStringContainsString('may edit every related record', $e->getMessage());
		}

		$this->assertSame([], $this->asked);
	}

	public function testChildrenOfAnotherOwnerAreNotPartOfTheFamily(): void {
		$this->children([$this->object('c1', 'carol')]);
		$this->refused = ['c1'];

		$this->rights->require($this->record(), 'assign');

		$this->assertSame([], $this->asked);
	}
}
