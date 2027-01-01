<?php

/**
 * Unit tests for PermissionAsk: who asks and about what, the object's own
 * register winning over the one passed in, and the check it builds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class PermissionAskTest extends TestCase {

	/**
	 * An ask without an object keeps the register it was given.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectTheGivenRegisterIsKept(): void {
		$ask = (new PermissionAsk(schema: new Schema(), action: 'create'))
			->askedBy(userId: 'alice', objectOwner: null)
			->about(object: null, register: '7');

		$this->assertSame('create', $ask->action);
		$this->assertSame('alice', $ask->userId);
		$this->assertNull($ask->objectOwner);
		$this->assertNull($ask->object);
		$this->assertSame('7', $ask->register);
	}//end testWithoutAnObjectTheGivenRegisterIsKept()

	/**
	 * The object's own register wins over the register passed in.
	 *
	 * @return void
	 */
	public function testTheObjectsOwnRegisterWins(): void {
		$object = new ObjectEntity();
		$object->setRegister('12');

		$ask = (new PermissionAsk(schema: new Schema(), action: 'read'))->about(object: $object, register: '7');

		$this->assertSame($object, $ask->object);
		$this->assertSame('12', $ask->register);
	}//end testTheObjectsOwnRegisterWins()

	/**
	 * An object without a register falls back to the register passed in.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutARegisterFallsBackToTheGivenOne(): void {
		$ask = (new PermissionAsk(schema: new Schema(), action: 'read'))->about(object: new ObjectEntity(), register: '7');

		$this->assertSame('7', $ask->register);
	}//end testAnObjectWithoutARegisterFallsBackToTheGivenOne()

	/**
	 * The check carries the schema, action, user, owner and the object's organisation.
	 *
	 * @return void
	 */
	public function testTheCheckCarriesWhatWasAsked(): void {
		$schema = new Schema();
		$object = new ObjectEntity();
		$object->setOrganisation('org-a');

		$check = (new PermissionAsk(schema: $schema, action: 'update'))
			->askedBy(userId: 'alice', objectOwner: 'bob')
			->about(object: $object, register: null)
			->check();

		$this->assertSame($schema, $check->schema);
		$this->assertSame('update', $check->action);
		$this->assertSame('alice', $check->userId);
		$this->assertSame('bob', $check->objectOwner);
		$this->assertSame($object, $check->object);
		$this->assertSame('org-a', $check->objectOrganisation);
	}//end testTheCheckCarriesWhatWasAsked()

	/**
	 * A check without an object has no object data.
	 *
	 * @return void
	 */
	public function testACheckWithoutAnObjectHasNoObjectData(): void {
		$check = (new PermissionAsk(schema: new Schema(), action: 'create'))->askedBy(userId: null, objectOwner: null)->check();

		$this->assertNull($check->userId);
		$this->assertNull($check->object);
		$this->assertNull($check->objectData);
	}//end testACheckWithoutAnObjectHasNoObjectData()
}//end class
