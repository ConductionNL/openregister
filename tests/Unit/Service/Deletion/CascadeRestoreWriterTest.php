<?php

/**
 * Unit tests for CascadeRestoreWriter: the root alone, or everything in one transaction.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Deletion
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- fixtures named by their type.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Service\Deletion\CascadeRelink;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreWriter;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestorePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreResult::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestorePlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
final class CascadeRestoreWriterTest extends TestCase {
	private MagicMapperInterface&MockObject $objects;
	private ObjectOperationsInterface&MockObject $operations;
	private IDBConnection&MockObject $db;
	private CascadeRestoreWriter $writer;

	protected function setUp(): void {
		parent::setUp();
		$this->objects    = $this->createMock(MagicMapperInterface::class);
		$this->operations = $this->createMock(ObjectOperationsInterface::class);
		$this->db         = $this->createMock(IDBConnection::class);
		$this->writer     = new CascadeRestoreWriter(
			store: new CascadeRestoreStore(
				auditTrails: $this->createMock(AuditTrailMapperInterface::class),
				objects: $this->objects,
				operations: $this->operations,
				db: $this->db
			)
		);
	}//end setUp()

	private static function entity(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end entity()

	private static function plan(): CascadeRestorePlan {
		return new CascadeRestorePlan(
			root: 'root',
			cascadeKnown: true,
			items: [
				new CascadeRestoreItem(class: CascadeRestoreService::CLASS_RESTORE, reason: 'r', subject: new CascadeRestoreSubject(uuid: 'dep')),
				new CascadeRestoreItem(
					class: CascadeRestoreService::CLASS_RELINK,
					reason: 'r',
					subject: new CascadeRestoreSubject(uuid: 'sur'),
					relink: new CascadeRelink(property: 'lead', relinkTo: 'root', register: '7', schemaRef: '2')
				),
				new CascadeRestoreItem(class: CascadeRestoreService::CLASS_CHANGED, reason: 'r', subject: new CascadeRestoreSubject(uuid: 'chg')),
			]
		);
	}//end plan()

	public function testRestoreRootRestoresOnlyTheRootOutsideATransaction(): void {
		$this->db->expects(self::never())->method('beginTransaction');
		$this->objects->expects(self::once())->method('restoreObject')->with('root')->willReturn(self::entity('root'));

		$result = $this->writer->restoreRoot(root: self::entity('root'));

		self::assertSame([], $result->dependants);
		self::assertSame(0, $result->relinked);
	}//end testRestoreRootRestoresOnlyTheRootOutsideATransaction()

	public function testRestoreAllRestoresTheRootAndDependantsAndRelinksSurvivorsThenCommits(): void {
		$restored = [];
		$this->objects->method('restoreObject')->willReturnCallback(
			static function (string $uuid) use (&$restored): ObjectEntity {
				$restored[] = $uuid;

				return self::entity($uuid);
			}
		);
		$patches = [];
		$this->operations->method('patchObject')->willReturnCallback(
			static function (ObjectPatch $patch) use (&$patches): ObjectEntity {
				$patches[] = $patch;

				return self::entity($patch->objectId);
			}
		);
		$this->db->expects(self::once())->method('beginTransaction');
		$this->db->expects(self::once())->method('commit');
		$this->db->expects(self::never())->method('rollBack');

		$plan   = self::plan();
		$result = $this->writer->restoreAll(root: self::entity('root'), plan: $plan);

		self::assertSame(['root', 'dep'], $restored);
		self::assertCount(1, $patches);
		self::assertSame('sur', $patches[0]->objectId);
		self::assertSame(['lead' => 'root'], $patches[0]->data);
		self::assertSame('7', $patches[0]->target->register);
		self::assertSame('2', $patches[0]->target->schema);
		self::assertSame(1, $result->relinked);
		self::assertCount(1, $result->dependants);
		self::assertSame($plan, $result->plan);
	}//end testRestoreAllRestoresTheRootAndDependantsAndRelinksSurvivorsThenCommits()

	public function testAFailedWriteRollsBackAndIsRethrown(): void {
		$this->objects->method('restoreObject')->willReturnCallback(static fn (string $uuid): ObjectEntity => self::entity($uuid));
		$this->operations->method('patchObject')->willThrowException(new RuntimeException('patch failed'));
		$this->db->expects(self::once())->method('rollBack');
		$this->db->expects(self::never())->method('commit');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('patch failed');
		$this->writer->restoreAll(root: self::entity('root'), plan: self::plan());
	}//end testAFailedWriteRollsBackAndIsRethrown()
}//end class
