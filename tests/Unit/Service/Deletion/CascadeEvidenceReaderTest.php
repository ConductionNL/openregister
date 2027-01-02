<?php

/**
 * Unit tests for CascadeEvidenceReader: the rows a delete wrote, deduplicated, and the objects they name.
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

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Deletion\CascadeEvidenceReader;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreStore;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeEvidenceReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreStore::class)]
final class CascadeEvidenceReaderTest extends TestCase {
	private const ROOT = 'root-1';

	private AuditTrailMapperInterface&MockObject $auditTrails;
	private MagicMapperInterface&MockObject $objects;
	private CascadeEvidenceReader $reader;

	protected function setUp(): void {
		parent::setUp();
		$this->auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$this->objects     = $this->createMock(MagicMapperInterface::class);
		$this->reader      = new CascadeEvidenceReader(
			store: new CascadeRestoreStore(
				auditTrails: $this->auditTrails,
				objects: $this->objects,
				operations: $this->createMock(ObjectOperationsInterface::class),
				db: $this->createMock(IDBConnection::class)
			)
		);
	}//end setUp()

	private static function row(string $uuid, string $action, array $changed=[]): AuditTrail {
		$row = new AuditTrail();
		$row->setObjectUuid($uuid);
		$row->setAction($action);
		$row->setChanged($changed);

		return $row;
	}//end row()

	public function testRowsAsksForTheThreeCascadeActionsOfTheRootOneOverTheCap(): void {
		$rows = [self::row('a', CascadeRestoreService::ACTION_CASCADE_DELETE)];
		$this->auditTrails->expects(self::once())->method('findTriggeredActions')->willReturnCallback(
			static function (string $triggerObject, ActionLookupOptions $options) use ($rows): array {
				self::assertSame(self::ROOT, $triggerObject);
				self::assertSame(
					[
						CascadeRestoreService::ACTION_CASCADE_DELETE,
						CascadeRestoreService::ACTION_SET_NULL,
						CascadeRestoreService::ACTION_SET_DEFAULT,
					],
					$options->actions
				);
				self::assertSame(CascadeRestoreService::MAX_ROWS + 1, $options->limit);

				return $rows;
			}
		);

		self::assertSame($rows, $this->reader->rows(rootUuid: self::ROOT));
	}//end testRowsAsksForTheThreeCascadeActionsOfTheRootOneOverTheCap()

	public function testRowsRefusesACascadeOverTheCap(): void {
		$this->auditTrails->method('findTriggeredActions')->willReturn(
			array_fill(0, CascadeRestoreService::MAX_ROWS + 1, self::row('a', CascadeRestoreService::ACTION_CASCADE_DELETE))
		);

		$this->expectException(CascadeRestoreRefusedException::class);
		$this->reader->rows(rootUuid: self::ROOT);
	}//end testRowsRefusesACascadeOverTheCap()

	public function testRowsAcceptsExactlyTheCap(): void {
		$this->auditTrails->method('findTriggeredActions')->willReturn(
			array_fill(0, CascadeRestoreService::MAX_ROWS, self::row('a', CascadeRestoreService::ACTION_CASCADE_DELETE))
		);

		self::assertCount(CascadeRestoreService::MAX_ROWS, $this->reader->rows(rootUuid: self::ROOT));
	}//end testRowsAcceptsExactlyTheCap()

	public function testDistinctKeepsOneRowPerObjectActionAndPropertyAndDropsTheRootAndEmptyUuids(): void {
		$first  = self::row('a', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead']);
		$second = self::row('a', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'owner']);
		$third  = self::row('a', CascadeRestoreService::ACTION_CASCADE_DELETE);
		$rows   = [
			$first,
			self::row('a', CascadeRestoreService::ACTION_SET_NULL, ['property' => 'lead']),
			$second,
			$third,
			self::row(self::ROOT, CascadeRestoreService::ACTION_CASCADE_DELETE),
			self::row('', CascadeRestoreService::ACTION_CASCADE_DELETE),
		];

		self::assertSame([$first, $second, $third], $this->reader->distinct(rows: $rows, rootUuid: self::ROOT));
	}//end testDistinctKeepsOneRowPerObjectActionAndPropertyAndDropsTheRootAndEmptyUuids()

	public function testFoundLooksUpEachDependantOnceAndKeysThemByUuid(): void {
		$a = new ObjectEntity();
		$a->setUuid('a');
		$b = new ObjectEntity();
		$b->setUuid('b');
		$this->objects->expects(self::once())->method('findStoredAcrossAllMagicTablesIncludingDeleted')
			->with(['a', 'b'])->willReturn([$a, $b]);

		$found = $this->reader->found(
			rows: [
				self::row('a', CascadeRestoreService::ACTION_CASCADE_DELETE),
				self::row('a', CascadeRestoreService::ACTION_SET_NULL),
				self::row(self::ROOT, CascadeRestoreService::ACTION_CASCADE_DELETE),
				self::row('b', CascadeRestoreService::ACTION_SET_NULL),
			],
			rootUuid: self::ROOT
		);

		self::assertSame(['a' => $a, 'b' => $b], $found);
	}//end testFoundLooksUpEachDependantOnceAndKeysThemByUuid()

	public function testFoundWithoutDependantsAsksTheStoreNothing(): void {
		$this->objects->expects(self::never())->method('findStoredAcrossAllMagicTablesIncludingDeleted');

		self::assertSame([], $this->reader->found(rows: [self::row(self::ROOT, CascadeRestoreService::ACTION_CASCADE_DELETE)], rootUuid: self::ROOT));
	}//end testFoundWithoutDependantsAsksTheStoreNothing()
}//end class
