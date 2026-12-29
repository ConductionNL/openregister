<?php

/**
 * The permission questions of an object action: a held right, and a self-assign that owning the object cannot grant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRights;
use OCA\OpenRegister\Service\ObjectAction\RightCheck;
use PHPUnit\Framework\TestCase;

class ObjectActionRightsTest extends TestCase {

	/**
	 * The questions the permission layer was asked.
	 *
	 * @var list<PermissionAsk>
	 */
	private array $asked = [];

	private bool $answer = true;

	private array $matrixRows = [];

	private ObjectActionRights $rights;

	protected function setUp(): void {
		$permissions = $this->createMock(ObjectAccessInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask): bool {
				$this->asked[] = $ask;
				return $this->answer;
			}
		);
		$permissions->method('matrixWithAppRows')->willReturnCallback(fn (Schema $schema, array $matrix): array => ['rows' => $this->matrixRows]);

		$this->rights = new ObjectActionRights($permissions);
	}

	private function schema(array $authorization): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);

		return $schema;
	}

	private function owned(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner('owner-1');
		$object->setAuthorization([ObjectAccessInterface::OWNER_GROUP_KEY => 'owners', 'read' => ['staff']]);

		return $object;
	}

	public function testHoldsAsksForTheRightAsTheUserWithTheObjectsOwner(): void {
		$object = $this->owned();
		$schema = $this->schema([]);

		$held = $this->rights->holds(new RightCheck($schema, 'approve', $object), 'alice');

		$this->assertTrue($held);
		$this->assertCount(1, $this->asked);
		$this->assertSame($schema, $this->asked[0]->schema);
		$this->assertSame('approve', $this->asked[0]->action);
		$this->assertSame('alice', $this->asked[0]->userId);
		$this->assertSame('owner-1', $this->asked[0]->objectOwner);
		$this->assertSame($object, $this->asked[0]->object);
	}

	public function testHoldsReportsTheDenialAndAcceptsASelectionWithoutObject(): void {
		$this->answer = false;

		$this->assertFalse($this->rights->holds(new RightCheck($this->schema([]), 'approve', null), null));
		$this->assertNull($this->asked[0]->objectOwner);
		$this->assertNull($this->asked[0]->object);
		$this->assertNull($this->asked[0]->userId);
	}

	public function testSelfAssignNotNamedBySchemaIsNeverAskedAbout(): void {
		$this->assertFalse($this->rights->selfAssignHolds(new RightCheck($this->schema(['read' => ['staff']]), 'claim', $this->owned()), 'claim', 'alice'));
		$this->assertSame([], $this->asked);
	}

	public function testSelfAssignNamedByARuleIsAskedWithoutOwnerOrOwningGroup(): void {
		$object = $this->owned();
		$schema = $this->schema(['claim' => ['staff']]);

		$held = $this->rights->selfAssignHolds(new RightCheck($schema, 'claim', $object), 'claim', 'alice');

		$this->assertTrue($held);
		$probe = $this->asked[0]->object;
		$this->assertNotSame($object, $probe);
		$this->assertNull($this->asked[0]->objectOwner);
		$this->assertNull($probe->getOwner());
		$this->assertSame(['read' => ['staff']], $probe->getAuthorization());
		$this->assertSame('owner-1', $object->getOwner());
		$this->assertArrayHasKey(ObjectAccessInterface::OWNER_GROUP_KEY, $object->getAuthorization());
	}

	public function testSelfAssignNamedByAMatrixRowIsAskedAndAnOtherRowIsNot(): void {
		$schema = $this->schema([ObjectAccessInterface::MATRIX_KEY => [['actions' => ['read']]]]);

		$this->matrixRows = ['skip', ['actions' => ['read', ' claim ']]];
		$this->assertTrue($this->rights->selfAssignHolds(new RightCheck($schema, 'claim', null), 'claim', 'alice'));
		$this->assertCount(1, $this->asked);
		$this->assertNull($this->asked[0]->object);

		$this->matrixRows = [['actions' => ['read']], ['title' => 'claim']];
		$this->assertFalse($this->rights->selfAssignHolds(new RightCheck($schema, 'claim', null), 'claim', 'alice'));
		$this->assertCount(1, $this->asked);
	}

	public function testSelfAssignIsFalseWhenTheMatrixIsNotAnArrayOrHasNoRows(): void {
		$this->assertFalse(
			$this->rights->selfAssignHolds(new RightCheck($this->schema([ObjectAccessInterface::MATRIX_KEY => 'x']), 'claim', null), 'claim', 'alice')
		);

		$this->matrixRows = [];
		$this->assertFalse(
			$this->rights->selfAssignHolds(new RightCheck($this->schema([ObjectAccessInterface::MATRIX_KEY => []]), 'claim', null), 'claim', 'alice')
		);
		$this->assertSame([], $this->asked);
	}

	public function testSelfAssignFollowsTheDenialOfThePermissionLayer(): void {
		$this->answer = false;

		$this->assertFalse($this->rights->selfAssignHolds(new RightCheck($this->schema(['claim' => ['staff']]), 'claim', null), 'claim', 'alice'));
		$this->assertCount(1, $this->asked);
	}
}
