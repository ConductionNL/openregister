<?php

/**
 * Unit tests for GraphReopenRight.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Lifecycle\GraphReopenRight;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Whether the acting user may reopen a graph-mode object.
 */
class GraphReopenRightTest extends TestCase {

	/**
	 * The right, with the guard's answer and whether the schema can be read.
	 *
	 * @param bool $allowed What the guard answers.
	 * @param bool $found   Whether the schema can be read.
	 *
	 * @return GraphReopenRight The right.
	 */
	private function right(bool $allowed, bool $found=true): GraphReopenRight {
		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		if ($found === true) {
			$schemas->method('find')->willReturn(new Schema());
		} else {
			$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		}

		$access = $this->createMock(originalClassName: ObjectAccessInterface::class);
		$access->method('hasPermission')->willReturn($allowed);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new GraphReopenRight(schemaMapper: $schemas, permissionHandler: $access, userSession: $session);
	}//end right()

	/**
	 * A closed object in the given schema.
	 *
	 * @param string|null $schemaId The schema reference.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function closed(?string $schemaId): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schemaId);
		$object->setOwner('bob');

		return $object;
	}//end closed()

	/**
	 * The reopen is offered when the guard grants the right it requires.
	 *
	 * @return void
	 */
	public function testGrantedRightOffersTheReopen(): void {
		$this->assertTrue(condition: $this->right(allowed: true)->mayReopen(object: self::closed(schemaId: 'steps'), requires: 'update'));
	}//end testGrantedRightOffersTheReopen()

	/**
	 * The reopen is not offered when the guard refuses.
	 *
	 * @return void
	 */
	public function testRefusedRightHidesTheReopen(): void {
		$this->assertFalse(condition: $this->right(allowed: false)->mayReopen(object: self::closed(schemaId: 'steps'), requires: 'update'));
	}//end testRefusedRightHidesTheReopen()

	/**
	 * An object without a schema, or whose schema cannot be read, may not be reopened.
	 *
	 * @return void
	 */
	public function testNoReadableSchemaHidesTheReopen(): void {
		$this->assertFalse(condition: $this->right(allowed: true)->mayReopen(object: self::closed(schemaId: null), requires: 'update'));
		$this->assertFalse(condition: $this->right(allowed: true)->mayReopen(object: self::closed(schemaId: ''), requires: 'update'));
		$this->assertFalse(condition: $this->right(allowed: true, found: false)->mayReopen(object: self::closed(schemaId: 'steps'), requires: 'update'));
	}//end testNoReadableSchemaHidesTheReopen()
}//end class
