<?php

/**
 * SyncObjectRights: whether a harvest may create or update a local object, as the caller's permissions say.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Sync\SyncObjectRights;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Sync\SyncObjectRights::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SyncObjectRightsTest extends TestCase {

	private PermissionCheckInterface&MockObject $permissions;

	private SchemaMapperInterface&MockObject $schemas;

	protected function setUp(): void {
		$this->permissions = $this->createMock(PermissionCheckInterface::class);
		$this->schemas     = $this->createMock(SchemaMapperInterface::class);
	}

	private function rights(): SyncObjectRights {
		return new SyncObjectRights($this->permissions, $this->schemas);
	}

	public function testANewObjectNeedsTheCreateRightOnTheTargetSchema(): void {
		$source = new Source();
		$source->setTargetSchema(12);
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with('12')->willReturn($schema);
		$this->permissions->expects($this->once())->method('hasPermission')->with(
			$this->callback(static fn (PermissionAsk $ask): bool => $ask->schema === $schema && $ask->action === 'create')
		)->willReturn(true);

		$this->assertTrue($this->rights()->mayChange($source, null));
	}

	public function testAnExistingObjectNeedsTheUpdateRightAsItsOwnerWouldAsk(): void {
		$local = new ObjectEntity();
		$local->setSchema('7');
		$local->setOwner('alice');
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with(7)->willReturn($schema);
		$this->permissions->expects($this->once())->method('hasPermission')->with(
			$this->callback(
				static fn (PermissionAsk $ask): bool => $ask->schema === $schema
					&& $ask->action === 'update'
					&& $ask->userId === null
					&& $ask->objectOwner === 'alice'
					&& $ask->object === $local
			)
		)->willReturn(false);

		$this->assertFalse($this->rights()->mayChange(new Source(), $local));
	}

	public function testAFailureWhileAskingMeansNo(): void {
		$source = new Source();
		$source->setTargetSchema(12);
		$this->schemas->method('find')->willThrowException(new \RuntimeException('schema gone'));

		$this->assertFalse($this->rights()->mayChange($source, null));
	}

	public function testAFailureInThePermissionCheckMeansNo(): void {
		$source = new Source();
		$source->setTargetSchema(12);
		$this->schemas->method('find')->willReturn(new Schema());
		$this->permissions->method('hasPermission')->willThrowException(new \RuntimeException('check failed'));

		$this->assertFalse($this->rights()->mayChange($source, null));
	}
}
