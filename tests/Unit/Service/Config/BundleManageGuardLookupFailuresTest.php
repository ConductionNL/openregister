<?php

/**
 * BundleManageGuard: lookups that throw refuse, and a components list that is no list names nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\BundleManageCaller;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Config\BundleManageGuard::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\BundleManageCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterSchemaMappers::class)]
class BundleManageGuardLookupFailuresTest extends TestCase {

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private IGroupManager&MockObject $groups;

	private BundleManageGuard $guard;

	/**
	 * A signed-in non-administrator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->groups    = $this->createMock(IGroupManager::class);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->guard = new BundleManageGuard(new RegisterSchemaMappers($this->registers, $this->schemas), new BundleManageCaller($session, $this->groups));
	}//end setUp()

	/**
	 * A schema lookup that throws refuses the bundle.
	 *
	 * @return void
	 */
	public function testAFailingSchemaLookupRefuses(): void {
		$this->schemas->method('findAllByIdentifier')->willThrowException(new RuntimeException('db down'));

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('This bundle would change a schema you may not manage');

		$this->guard->assertAllowed(['components' => ['schemas' => ['publication' => []]]]);
	}//end testAFailingSchemaLookupRefuses()

	/**
	 * A group lookup that throws admits nobody.
	 *
	 * @return void
	 */
	public function testAFailingGroupLookupRefuses(): void {
		$schema = new Schema();
		$schema->setAuthorization(['manage' => ['editors']]);
		$this->schemas->method('findAllByIdentifier')->willReturn([$schema]);
		$this->groups->method('getUserGroupIds')->willThrowException(new RuntimeException('ldap down'));

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('This bundle would change a schema you may not manage');

		$this->guard->assertAllowed(['components' => ['schemas' => ['publication' => []]]]);
	}//end testAFailingGroupLookupRefuses()

	/**
	 * Components that are no list name nothing to check.
	 *
	 * @return void
	 */
	public function testComponentsThatAreNoListNameNothing(): void {
		$this->registers->expects($this->never())->method('findAllByIdentifier');
		$this->schemas->expects($this->never())->method('findAllByIdentifier');

		$this->guard->assertAllowed(['components' => ['registers' => 'publicatie', 'schemas' => 7]]);
		$this->addToAssertionCount(1);
	}//end testComponentsThatAreNoListNameNothing()
}//end class
