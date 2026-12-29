<?php

/**
 * The permission questions of an object action, and the self-assign rule that ownership never grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRights;
use OCA\OpenRegister\Service\ObjectAction\RightCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectActionRights::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(RightCheck::class)]
class ObjectActionRightsTest extends TestCase {

	private ObjectAccessInterface&MockObject $permissions;

	private ObjectActionRights $rights;

	/** @var array<int, PermissionAsk> The questions the permission check was asked. */
	private array $asked = [];

	protected function setUp(): void {
		$this->asked       = [];
		$this->permissions = $this->createMock(ObjectAccessInterface::class);
		$this->rights      = new ObjectActionRights(permissions: $this->permissions);
	}

	private function answer(bool $granted): void {
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($granted): bool {
				$this->asked[] = $ask;
				return $granted;
			}
		);
	}

	private function schema(array $authorization): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);

		return $schema;
	}

	private function ownedObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner('alice');
		$object->setAuthorization([ObjectAccessInterface::OWNER_GROUP_KEY => 'sales', 'read' => ['staff']]);

		return $object;
	}

	public function testHoldsAsksForTheRightAsTheUserAboutTheObjectsOwner(): void {
		$this->answer(true);
		$object = $this->ownedObject();

		$held = $this->rights->holds(check: new RightCheck($this->schema([]), 'approve', $object), userId: 'bob');

		$this->assertTrue($held);
		$this->assertCount(1, $this->asked);
		$this->assertSame('approve', $this->asked[0]->action);
		$this->assertSame('bob', $this->asked[0]->userId);
		$this->assertSame('alice', $this->asked[0]->objectOwner);
		$this->assertSame($object, $this->asked[0]->object);
	}

	public function testHoldsForASelectionHasNoOwner(): void {
		$this->answer(false);

		$held = $this->rights->holds(check: new RightCheck($this->schema([]), 'approve', null), userId: 'bob');

		$this->assertFalse($held);
		$this->assertNull($this->asked[0]->objectOwner);
		$this->assertNull($this->asked[0]->object);
	}

	public function testASelfAssignTheSchemaDoesNotNameIsNeverAsked(): void {
		$this->permissions->expects($this->never())->method('hasPermission');

		$held = $this->rights->selfAssignHolds(check: new RightCheck($this->schema(['read' => ['staff']]), 'claim', null), key: 'claim', userId: 'bob');

		$this->assertFalse($held);
	}

	public function testANamedSelfAssignIsAskedWithoutTheObjectsOwnerOrOwningGroup(): void {
		$this->answer(true);
		$object = $this->ownedObject();

		$held = $this->rights->selfAssignHolds(check: new RightCheck($this->schema(['claim' => ['staff']]), 'claim', $object), key: 'claim', userId: 'alice');

		$this->assertTrue($held);
		$this->assertNull($this->asked[0]->objectOwner);
		$probe = $this->asked[0]->object;
		$this->assertNotSame($object, $probe);
		$this->assertNull($probe->getOwner());
		$this->assertSame(['read' => ['staff']], $probe->getAuthorization());
		$this->assertSame('alice', $object->getOwner());
		$this->assertSame('sales', $object->getAuthorization()[ObjectAccessInterface::OWNER_GROUP_KEY]);
	}

	public function testANamedSelfAssignThePermissionCheckRefusesIsNotHeld(): void {
		$this->answer(false);

		$held = $this->rights->selfAssignHolds(check: new RightCheck($this->schema(['claim' => ['staff']]), 'claim', null), key: 'claim', userId: 'bob');

		$this->assertFalse($held);
		$this->assertNull($this->asked[0]->object);
	}

	public function testAMatrixRowNamingTheActionNamesIt(): void {
		$this->answer(true);
		$schema = $this->schema([ObjectAccessInterface::MATRIX_KEY => ['rows' => []]]);
		$this->permissions->method('matrixWithAppRows')->willReturn(['rows' => ['skip', ['actions' => ['read', ' claim ']]]]);

		$held = $this->rights->selfAssignHolds(check: new RightCheck($schema, 'claim', null), key: 'claim', userId: 'bob');

		$this->assertTrue($held);
	}

	public function testMatrixRowsThatDoNotNameTheActionLeaveItUnnamed(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$schema = $this->schema([ObjectAccessInterface::MATRIX_KEY => ['rows' => []]]);
		$this->permissions->method('matrixWithAppRows')->willReturn(['rows' => [['actions' => ['read']], 'not a row']]);

		$held = $this->rights->selfAssignHolds(check: new RightCheck($schema, 'claim', null), key: 'claim', userId: 'bob');

		$this->assertFalse($held);
	}

	public function testAMatrixWithoutRowsLeavesTheActionUnnamed(): void {
		$this->permissions->expects($this->never())->method('hasPermission');
		$schema = $this->schema([ObjectAccessInterface::MATRIX_KEY => ['rows' => []]]);
		$this->permissions->method('matrixWithAppRows')->willReturn([]);

		$held = $this->rights->selfAssignHolds(check: new RightCheck($schema, 'claim', null), key: 'claim', userId: 'bob');

		$this->assertFalse($held);
	}
}
