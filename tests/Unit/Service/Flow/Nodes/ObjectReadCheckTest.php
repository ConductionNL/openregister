<?php

/**
 * ObjectReadCheck: the read rights are asked under the object's own schema.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadRightsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadCheck;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ObjectReadCheck::class)]
class ObjectReadCheckTest extends TestCase {

	/**
	 * The object's schema is loaded by its id and handed to the read rights with the reader's uid.
	 *
	 * @return void
	 */
	public function testAsksTheReadRightsUnderTheObjectsSchema(): void {
		$object = new ObjectEntity();
		$object->setSchema('42');
		$schema = new Schema();

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('42')->willReturn($schema);

		$read = $this->createMock(ObjectReadRightsInterface::class);
		$read->expects($this->once())->method('mayRead')
			->with('alice', $object, $schema)
			->willReturn(true);

		$this->assertTrue((new ObjectReadCheck($read, $schemas))->mayRead(reader: $this->user('alice'), object: $object));
	}

	/**
	 * A refusal from the read rights is a refusal.
	 *
	 * @return void
	 */
	public function testARefusalIsPassedOn(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$read = $this->createMock(ObjectReadRightsInterface::class);
		$read->method('mayRead')->willReturn(false);

		$this->assertFalse((new ObjectReadCheck($read, $schemas))->mayRead(reader: $this->user('bob'), object: new ObjectEntity()));
	}

	/**
	 * A schema that cannot be loaded is not guessed at: the failure reaches the caller, which fails closed.
	 *
	 * @return void
	 */
	public function testASchemaThatCannotBeLoadedThrows(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$read = $this->createMock(ObjectReadRightsInterface::class);
		$read->expects($this->never())->method('mayRead');

		$this->expectException(RuntimeException::class);
		(new ObjectReadCheck($read, $schemas))->mayRead(reader: $this->user('carol'), object: new ObjectEntity());
	}

	/**
	 * An account with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}
}
