<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Whether the acting user holds an action's right: the plain check asks the
 * permission service about the object as it is, and the self-assign check only
 * asks when the schema names the key, and then about the object without its owner.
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectActionRights::class)]
#[UsesClass(RightCheck::class)]
#[UsesClass(PermissionAsk::class)]
final class ObjectActionRightsTest extends TestCase {

	/** @var ObjectAccessInterface&MockObject */
	private ObjectAccessInterface $access;

	/** @var array<int, PermissionAsk> The asks the permission service received, in order. */
	private array $asks = [];

	protected function setUp(): void {
		$this->access = $this->createMock(ObjectAccessInterface::class);
	}

	/**
	 * Let the permission service answer `$answer` and remember every ask.
	 *
	 * @param bool $answer What hasPermission answers.
	 *
	 * @return void
	 */
	private function answer(bool $answer): void {
		$this->access->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($answer): bool {
				$this->asks[] = $ask;
				return $answer;
			}
		);
	}

	/**
	 * A schema with the given authorization block.
	 *
	 * @param array<string, mixed>|null $authorization The block.
	 *
	 * @return Schema
	 */
	private function schema(?array $authorization): Schema {
		$schema = new Schema();
		$schema->setAuthorization($authorization);

		return $schema;
	}

	/**
	 * An object owned by `bob` whose authorization carries an owner group and a read rule.
	 *
	 * @return ObjectEntity
	 */
	private function ownedObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setOwner('bob');
		$object->setRegister('7');
		$object->setAuthorization([ObjectAccessInterface::OWNER_GROUP_KEY => 'team-a', 'read' => ['staff']]);

		return $object;
	}

	private function rights(): ObjectActionRights {
		return new ObjectActionRights(permissions: $this->access);
	}

	/**
	 * Whether `alice` may assign herself to the object (key `assign_self`) under an update action.
	 *
	 * @param Schema            $schema The schema.
	 * @param ObjectEntity|null $object The object.
	 *
	 * @return bool
	 */
	private function selfAssign(Schema $schema, ?ObjectEntity $object): bool {
		return $this->rights()->selfAssignHolds(new RightCheck(schema: $schema, right: 'update', object: $object), 'assign_self', 'alice');
	}

	public function testHoldsAsksAboutTheRightTheUserAndTheObjectWithItsOwner(): void {
		$this->answer(true);
		$schema = $this->schema([]);
		$object = $this->ownedObject();

		$held = $this->rights()->holds(new RightCheck(schema: $schema, right: 'approve', object: $object), 'alice');

		$this->assertTrue($held);
		$this->assertCount(1, $this->asks);
		$ask = $this->asks[0];
		$this->assertSame($schema, $ask->schema);
		$this->assertSame('approve', $ask->action);
		$this->assertSame('alice', $ask->userId);
		$this->assertSame('bob', $ask->objectOwner);
		$this->assertSame($object, $ask->object);
		$this->assertSame('7', $ask->register);
	}

	public function testHoldsPassesARefusalOn(): void {
		$this->answer(false);

		$this->assertFalse($this->rights()->holds(new RightCheck(schema: $this->schema([]), right: 'approve', object: $this->ownedObject()), 'alice'));
	}

	public function testHoldsWithoutAnObjectAsksWithNoOwnerAndNoObject(): void {
		$this->answer(true);

		$this->assertTrue($this->rights()->holds(new RightCheck(schema: $this->schema([]), right: 'create', object: null), null));
		$this->assertNull($this->asks[0]->userId);
		$this->assertNull($this->asks[0]->objectOwner);
		$this->assertNull($this->asks[0]->object);
		$this->assertNull($this->asks[0]->register);
	}

	/**
	 * Authorization blocks that do not name `assign_self`: the permission service is never asked.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function blocksThatDoNotNameTheKey(): array {
		return [
			'no block'                  => [null],
			'an empty block'            => [[]],
			'the key set empty'         => [['assign_self' => []]],
			'the key set false'         => [['assign_self' => false]],
			'another key only'          => [['update' => ['staff']]],
			'a matrix that is no list'  => [['matrix' => 'assign_self']],
		];
	}

	#[DataProvider('blocksThatDoNotNameTheKey')]
	public function testSelfAssignDoesNotHoldWhenTheSchemaDoesNotNameTheKey(?array $authorization): void {
		$this->answer(true);
		$this->access->expects($this->never())->method('matrixWithAppRows');

		$held = $this->selfAssign(schema: $this->schema($authorization), object: $this->ownedObject());

		$this->assertFalse($held);
		$this->assertSame([], $this->asks);
	}

	public function testSelfAssignNamedInTheBlockAsksAboutTheObjectWithoutItsOwnership(): void {
		$this->answer(true);
		$schema = $this->schema(['assign_self' => ['staff']]);
		$object = $this->ownedObject();

		$held = $this->selfAssign(schema: $schema, object: $object);

		$this->assertTrue($held);
		$this->assertCount(1, $this->asks);
		$ask = $this->asks[0];
		$this->assertSame('assign_self', $ask->action);
		$this->assertSame('alice', $ask->userId);
		$this->assertNull($ask->objectOwner);
		$this->assertNotSame($object, $ask->object);
		$this->assertNull($ask->object->getOwner());
		$this->assertSame(['read' => ['staff']], $ask->object->getAuthorization());
		$this->assertSame('7', $ask->register);
	}

	public function testSelfAssignLeavesTheCallersObjectAsItWas(): void {
		$this->answer(true);
		$object = $this->ownedObject();

		$this->selfAssign(schema: $this->schema(['assign_self' => true]), object: $object);

		$this->assertSame('bob', $object->getOwner());
		$this->assertSame([ObjectAccessInterface::OWNER_GROUP_KEY => 'team-a', 'read' => ['staff']], $object->getAuthorization());
	}

	public function testSelfAssignWithoutAnObjectAsksAboutNoObject(): void {
		$this->answer(true);

		$this->assertTrue($this->selfAssign(schema: $this->schema(['assign_self' => true]), object: null));
		$this->assertNull($this->asks[0]->object);
		$this->assertNull($this->asks[0]->objectOwner);
	}

	public function testSelfAssignPassesARefusalOn(): void {
		$this->answer(false);

		$this->assertFalse($this->selfAssign(schema: $this->schema(['assign_self' => true]), object: $this->ownedObject()));
		$this->assertCount(1, $this->asks);
	}

	public function testSelfAssignNamedInAMatrixRowAsksThePermissionService(): void {
		$this->answer(true);
		$matrix = [['group' => 'staff', 'actions' => ['read']]];
		$schema = $this->schema(['matrix' => $matrix]);
		$this->access->expects($this->once())->method('matrixWithAppRows')->with($schema, $matrix)->willReturn(
			['rows' => [['group' => 'staff', 'actions' => ['read']], 'not a row', ['group' => 'clerks', 'actions' => [' assign_self ', 'update']]]]
		);

		$this->assertTrue($this->selfAssign(schema: $schema, object: $this->ownedObject()));
		$this->assertCount(1, $this->asks);
		$this->assertSame('assign_self', $this->asks[0]->action);
	}

	/**
	 * What matrixWithAppRows answers when no row names `assign_self`.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function matricesThatDoNotNameTheKey(): array {
		return [
			'no rows'               => [[]],
			'rows that are no list' => [['rows' => 'assign_self']],
			'rows without actions'  => [['rows' => [['group' => 'staff']]]],
			'rows with other keys'  => [['rows' => [['actions' => ['read', 'update']], ['actions' => 'assign']]]],
		];
	}

	#[DataProvider('matricesThatDoNotNameTheKey')]
	public function testSelfAssignDoesNotHoldWhenNoMatrixRowNamesTheKey(array $withAppRows): void {
		$this->answer(true);
		$this->access->method('matrixWithAppRows')->willReturn($withAppRows);

		$held = $this->selfAssign(schema: $this->schema(['matrix' => [['actions' => ['read']]]]), object: $this->ownedObject());

		$this->assertFalse($held);
		$this->assertSame([], $this->asks);
	}
}
