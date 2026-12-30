<?php

/**
 * RegisterFilesShareRefusals names the reasons a register's files may not be shared into Files.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\File\RegisterFilesShareRefusals;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * The group check, the schema authorisation check and the multitenancy check.
 */
final class RegisterFilesShareRefusalsTest extends TestCase {

	/**
	 * The refusals for a register with one schema `cases`.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param bool                      $groupExists   Whether the setting's group exists.
	 * @param bool                      $multitenancy  Whether multitenancy is on.
	 * @param string                    $permission    The setting's permission, read or edit.
	 *
	 * @return list<string> The reasons.
	 */
	private function refusals(?array $authorization, bool $groupExists = true, bool $multitenancy = false, string $permission = 'read'): array {
		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setAuthorization($authorization);
		$schemas = $this->createStub(SchemaMapperInterface::class);
		$schemas->method('findMultiple')->willReturn([$schema]);

		$appConfig = $this->createStub(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(json_encode(['enabled' => $multitenancy]));

		$groups = $this->createStub(IGroupManager::class);
		$groups->method('groupExists')->willReturn($groupExists);

		$register = new Register();
		$register->setSchemas(['7']);

		return (new RegisterFilesShareRefusals(schemas: $schemas, appConfig: $appConfig, groupManager: $groups))
			->refusals(register: $register, setting: ['group' => 'team', 'permission' => $permission]);
	}//end refusals()

	/**
	 * A schema that grants the group read without a condition refuses nothing.
	 *
	 * @return void
	 */
	public function testAnUnconditionalReadGrantRefusesNothing(): void {
		$this->assertSame([], $this->refusals(authorization: ['read' => ['team']]));
	}//end testAnUnconditionalReadGrantRefusesNothing()

	/**
	 * A group that does not exist is the only reason given.
	 *
	 * @return void
	 */
	public function testAMissingGroupIsRefused(): void {
		$this->assertSame(['group team does not exist'], $this->refusals(authorization: ['read' => ['team']], groupExists: false));
	}//end testAMissingGroupIsRefused()

	/**
	 * Multitenancy refuses the share whatever the schema grants.
	 *
	 * @return void
	 */
	public function testMultitenancyIsRefused(): void {
		$this->assertSame(
			['multitenancy is on, and a share cannot follow organisation scope'],
			$this->refusals(authorization: ['read' => ['team']], multitenancy: true)
		);
	}//end testMultitenancyIsRefused()

	/**
	 * An edit share needs update too; a schema that grants only read is named by its slug.
	 *
	 * @return void
	 */
	public function testAnEditShareNeedsAnUpdateGrant(): void {
		$this->assertSame(
			['schema cases does not grant update to team without a condition'],
			$this->refusals(authorization: ['read' => ['team']], permission: 'edit')
		);
	}//end testAnEditShareNeedsAnUpdateGrant()
}//end class
