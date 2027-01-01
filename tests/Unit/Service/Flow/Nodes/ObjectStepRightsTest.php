<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNoteAsRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepRights;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Every right check of a flow step fails closed.
 */
#[CoversClass(ObjectStepRights::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ObjectStepRightsTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private ObjectUpdateRightsInterface&MockObject $update;

	private ObjectReadRightsInterface&MockObject $read;

	private SchemaMapperInterface&MockObject $schemas;

	private IUser&MockObject $user;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->update  = $this->createMock(ObjectUpdateRightsInterface::class);
		$this->read    = $this->createMock(ObjectReadRightsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->user    = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
	}

	private function rights(?ObjectNoteAsRightsInterface $noteAs = null): ObjectStepRights {
		return new ObjectStepRights($this->objects, $this->update, $this->read, $this->schemas, $noteAs);
	}

	public function testRunAsHandsTheOperationToTheObjectLayerAndReturnsItsResult(): void {
		$operation = static fn (): string => 'done';
		$this->objects->expects($this->once())->method('runAs')->with($this->user, $operation)->willReturn('done');

		$this->assertSame('done', $this->rights()->runAs($this->user, $operation));
	}

	public function testRequireUpdateLetsAnAccountThatMayUpdateThrough(): void {
		$this->update->expects($this->once())->method('mayUpdateObject')->with('uuid-1', 'alice')->willReturn(true);

		$this->rights()->requireUpdate('uuid-1', $this->user, 'refused');
		$this->addToAssertionCount(1);
	}

	public function testRequireUpdateRefusesWithTheGivenMessage(): void {
		$this->update->method('mayUpdateObject')->willReturn(false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('You may not change this object.');
		$this->rights()->requireUpdate('uuid-1', $this->user, 'You may not change this object.');
	}

	public function testRequireUpdateTreatsAFailedCheckAsARefusal(): void {
		$this->update->method('mayUpdateObject')->willThrowException(new Exception('db down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('refused');
		$this->rights()->requireUpdate('uuid-1', $this->user, 'refused');
	}

	public function testMayNoteAsIsFalseWithoutANoteAsCheck(): void {
		$this->assertFalse($this->rights()->mayNoteAs('uuid-1', $this->user));
	}

	public function testMayNoteAsFollowsTheCheck(): void {
		$noteAs = $this->createMock(ObjectNoteAsRightsInterface::class);
		$noteAs->method('mayNoteAsOnObject')->with('uuid-1', 'alice')->willReturnOnConsecutiveCalls(true, false);

		$rights = $this->rights($noteAs);
		$this->assertTrue($rights->mayNoteAs('uuid-1', $this->user));
		$this->assertFalse($rights->mayNoteAs('uuid-1', $this->user));
	}

	public function testMayNoteAsIsFalseWhenTheCheckFails(): void {
		$noteAs = $this->createMock(ObjectNoteAsRightsInterface::class);
		$noteAs->method('mayNoteAsOnObject')->willThrowException(new Exception('cannot load'));

		$this->assertFalse($this->rights($noteAs)->mayNoteAs('uuid-1', $this->user));
	}

	public function testReadableByReturnsTheObjectWhenTheAccountMayRead(): void {
		$object = new ObjectEntity();
		$schema = new Schema();
		$this->objects->method('find')->willReturn($object);
		$this->schemas->expects($this->once())->method('find')->willReturn($schema);
		$this->read->expects($this->once())->method('mayRead')->with('alice', $object, $schema)->willReturn(true);

		$this->assertSame($object, $this->rights()->readableBy('uuid-1', $this->user));
	}

	public function testReadableByIsNullWhenTheAccountMayNotRead(): void {
		$this->objects->method('find')->willReturn(new ObjectEntity());
		$this->schemas->method('find')->willReturn(new Schema());
		$this->read->method('mayRead')->willReturn(false);

		$this->assertNull($this->rights()->readableBy('uuid-1', $this->user));
	}

	public function testReadableByIsNullWhenNoObjectIsFound(): void {
		$this->objects->method('find')->willReturn(null);
		$this->read->expects($this->never())->method('mayRead');

		$this->assertNull($this->rights()->readableBy('uuid-1', $this->user));
	}

	public function testReadableByIsNullWhenTheLookupFails(): void {
		$this->objects->method('find')->willThrowException(new Exception('gone'));

		$this->assertNull($this->rights()->readableBy('uuid-1', $this->user));
	}
}
