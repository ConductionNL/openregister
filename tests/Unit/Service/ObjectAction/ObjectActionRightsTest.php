<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The permission questions of an object action: a plain right is asked about
 * the object and its owner, a self-assign right only counts when the schema
 * names it, and is asked about a copy of the object without its owner.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRights;
use OCA\OpenRegister\Service\ObjectAction\RightCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectActionRights::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(RightCheck::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
final class ObjectActionRightsTest extends TestCase {

	/** @var array<int, PermissionAsk> The questions the gate was asked. */
	private array $asked = [];

	private function gate(bool $answer, array $matrixRows=[]): ObjectAccessInterface {
		$gate = $this->createMock(ObjectAccessInterface::class);
		$gate->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($answer): bool {
				$this->asked[] = $ask;
				return $answer;
			}
		);
		$gate->method('matrixWithAppRows')->willReturnCallback(
			static function (Schema $schema, array $matrix) use ($matrixRows): array {
				if ($matrixRows !== []) {
					return ['rows' => $matrixRows];
				}

				return ['rows' => ($matrix['rows'] ?? null)];
			}
		);

		return $gate;
	}

	private function schema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);

		return $schema;
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner('owner-1');
		$object->setRegister('7');
		$object->setAuthorization([ObjectAccessInterface::OWNER_GROUP_KEY => 'owners', 'read' => ['staff']]);

		return $object;
	}

	public function testARightIsAskedAboutTheObjectAndItsOwner(): void {
		$object = $this->object();
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertTrue($rights->holds(new RightCheck($this->schema(null), 'update', $object), 'alice'));

		$this->assertCount(1, $this->asked);
		$this->assertSame('update', $this->asked[0]->action);
		$this->assertSame('alice', $this->asked[0]->userId);
		$this->assertSame('owner-1', $this->asked[0]->objectOwner);
		$this->assertSame($object, $this->asked[0]->object);
		$this->assertSame('7', $this->asked[0]->register);
	}

	public function testARightAtSchemaLevelHasNoObjectAndNoOwner(): void {
		$rights = new ObjectActionRights($this->gate(false));

		$this->assertFalse($rights->holds(new RightCheck($this->schema(null), 'create', null), null));

		$this->assertNull($this->asked[0]->userId);
		$this->assertNull($this->asked[0]->objectOwner);
		$this->assertNull($this->asked[0]->object);
	}

	public function testASelfAssignNotNamedBySchemaIsNeverAskedAbout(): void {
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema(['read' => ['staff']]), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema(null), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertSame([], $this->asked);
	}

	public function testASelfAssignKeySetEmptyOrFalseIsNotNamed(): void {
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema(['claim' => []]), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema(['claim' => false]), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertSame([], $this->asked);
	}

	public function testASelfAssignNamedInARuleIsAskedAboutAnObjectWithoutItsOwner(): void {
		$object = $this->object();
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertTrue($rights->selfAssignHolds(new RightCheck($this->schema(['claim' => ['staff']]), 'claim', $object), 'claim', 'alice'));

		$this->assertCount(1, $this->asked);
		$this->assertSame('claim', $this->asked[0]->action);
		$this->assertSame('alice', $this->asked[0]->userId);
		$this->assertNull($this->asked[0]->objectOwner);
		$probe = $this->asked[0]->object;
		$this->assertNotSame($object, $probe);
		$this->assertNull($probe->getOwner());
		$this->assertSame(['read' => ['staff']], $probe->getAuthorization());
		// The caller's own object keeps its owner and owning group.
		$this->assertSame('owner-1', $object->getOwner());
		$this->assertSame('owners', $object->getAuthorization()[ObjectAccessInterface::OWNER_GROUP_KEY]);
	}

	public function testASelfAssignAtSchemaLevelAsksAboutNoObject(): void {
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertTrue($rights->selfAssignHolds(new RightCheck($this->schema(['claim' => ['staff']]), 'claim', null), 'claim', 'alice'));
		$this->assertNull($this->asked[0]->object);
	}

	public function testASelfAssignTheGateRefusesIsNotHeld(): void {
		$rights = new ObjectActionRights($this->gate(false));

		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema(['claim' => ['staff']]), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertCount(1, $this->asked);
	}

	public function testASelfAssignNamedInAMatrixRowIsAskedAbout(): void {
		$matrix = [ObjectAccessInterface::MATRIX_KEY => ['rows' => [['group' => 'staff', 'actions' => ['read', ' claim ']]]]];
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertTrue($rights->selfAssignHolds(new RightCheck($this->schema($matrix), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertCount(1, $this->asked);
	}

	public function testAMatrixRowThatDoesNotNameTheActionDoesNotCount(): void {
		$matrix = [ObjectAccessInterface::MATRIX_KEY => ['rows' => ['not a row', ['group' => 'staff', 'actions' => ['read']], ['group' => 'ops']]]];
		$rights = new ObjectActionRights($this->gate(true));

		$this->assertFalse($rights->selfAssignHolds(new RightCheck($this->schema($matrix), 'claim', $this->object()), 'claim', 'alice'));
		$this->assertSame([], $this->asked);
	}

	public function testAMatrixWithoutRowsOrNotAnArrayDoesNotCount(): void {
		$rights = new ObjectActionRights($this->gate(true));

		$empty  = new RightCheck($this->schema([ObjectAccessInterface::MATRIX_KEY => []]), 'claim', null);
		$scalar = new RightCheck($this->schema([ObjectAccessInterface::MATRIX_KEY => 'x']), 'claim', null);

		$this->assertFalse($rights->selfAssignHolds($empty, 'claim', 'alice'));
		$this->assertFalse($rights->selfAssignHolds($scalar, 'claim', 'alice'));
		$this->assertSame([], $this->asked);
	}

	public function testARowAddedByAnAppCounts(): void {
		$matrix = [ObjectAccessInterface::MATRIX_KEY => ['rows' => []]];
		$rights = new ObjectActionRights($this->gate(true, [['group' => 'apps', 'actions' => ['claim']]]));

		$this->assertTrue($rights->selfAssignHolds(new RightCheck($this->schema($matrix), 'claim', null), 'claim', 'alice'));
	}
}
