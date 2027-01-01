<?php

/**
 * DeleteRowRules::assertDeletable() against shared master data, called directly.
 *
 * A row in a register or a schema the caller's organisation only consumes is
 * refused before the delete right is asked; the register is asked first and
 * the schema second, each with the caller's organisations.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\Object\DeletableRow;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCA\OpenRegister\Service\SharedMasterDataServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\DeleteRowRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SharedMasterDataWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Service\DeclaredRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeleteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
final class DeleteRowRulesSharedMasterDataTest extends TestCase {

	private const ORGS = ['aaaaaaaa-0000-0000-0000-000000000001'];

	/**
	 * The tables asked, as "table#id".
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * Rules whose shared master data service refuses the given table.
	 *
	 * @param string|null                $refused    The table that is only consumed, or null for none.
	 * @param PermissionHandlerInterface $permission The delete right.
	 *
	 * @return DeleteRowRules
	 */
	private function rules(?string $refused, PermissionHandlerInterface $permission): DeleteRowRules {
		$shared = $this->createMock(SharedMasterDataServiceInterface::class);
		$shared->method('assertWritable')->willReturnCallback(
			function (DeclaredRow $row, array $activeOrgUuids) use ($refused): void {
				$this->assertSame(self::ORGS, $activeOrgUuids);
				$this->asked[] = $row->table . '#' . $row->id;
				if ($row->table === $refused) {
					throw new SharedMasterDataWriteException(holderUuid: 'holder', resourceType: $refused === SharedMasterDataService::SCHEMAS ? 'schema' : 'register');
				}
			}
		);
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('getUserActiveOrganisations')->willReturn(self::ORGS);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[SharedMasterDataService::class, $shared],
				[OrganisationServiceInterface::class, $organisations],
			]
		);

		return new DeleteRowRules(permissionHandler: $permission, container: $container);
	}//end rules()

	/**
	 * The row's register 4 and schema 9.
	 *
	 * @return RegisterSchema
	 */
	private static function table(): RegisterSchema {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(9);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * A row in a writable register whose schema is only consumed is refused, and the right is never asked.
	 *
	 * @return void
	 */
	public function testAConsumedSchemaRefusesTheRowAfterItsRegisterPasses(): void {
		$permission = $this->createMock(PermissionHandlerInterface::class);
		$permission->expects($this->never())->method('checkPermission');

		try {
			$this->rules(refused: SharedMasterDataService::SCHEMAS, permission: $permission)
				->assertDeletable(target: new DeletableRow(row: new ObjectEntity(), table: self::table()), caller: new DeleteCaller(userId: 'anna'));
			$this->fail('a row of a consumed schema was deletable');
		} catch (SharedMasterDataWriteException $e) {
			$this->assertSame('schema', $e->getResourceType());
		}

		$this->assertSame([SharedMasterDataService::REGISTERS . '#4', SharedMasterDataService::SCHEMAS . '#9'], $this->asked);
	}//end testAConsumedSchemaRefusesTheRowAfterItsRegisterPasses()

	/**
	 * A row whose register and schema are both writable goes on to the delete right.
	 *
	 * @return void
	 */
	public function testAWritableRowIsAskedTheDeleteRight(): void {
		$permission = $this->createMock(PermissionHandlerInterface::class);
		$permission->expects($this->once())->method('checkPermission');

		$this->rules(refused: null, permission: $permission)
			->assertDeletable(target: new DeletableRow(row: new ObjectEntity(), table: self::table()), caller: new DeleteCaller(userId: 'anna'));

		$this->assertSame([SharedMasterDataService::REGISTERS . '#4', SharedMasterDataService::SCHEMAS . '#9'], $this->asked);
	}//end testAWritableRowIsAskedTheDeleteRight()
}//end class
