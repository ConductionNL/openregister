<?php

/**
 * DraftPromoterBlankBaseTest — a draft that records no base version cannot be
 * rebuilt from the audit trail, so every field that differs from the live
 * object is a conflict and the trail is not asked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftPromotionWrites;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DraftPromoter::class)]
#[UsesClass(PermissionAsk::class)]
#[UsesClass(DraftService::class)]
#[UsesClass(DraftPromotionWrites::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftPromotionStore::class)]
#[UsesClass(DraftConflictException::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(DraftVersion::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\DraftAccess::class)]
final class DraftPromoterBlankBaseTest extends TestCase {

	/**
	 * An empty base version.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blankBases(): array {
		return ['empty' => ['']];
	}//end blankBases()

	#[DataProvider('blankBases')]
	public function testABlankBaseMakesEveryDifferingFieldAConflict(string $base): void {
		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturn(true);
		$draftVersions = $this->createMock(DraftVersionMapper::class);
		$auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$auditTrails->expects($this->never())->method('revertObjectWith');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$promoter = new DraftPromoter(
			drafts: new DraftService($draftVersions, $permissions),
			writes: new DraftPromotionWrites(draftVersions: $draftVersions, auditTrails: $auditTrails, objects: $objects, db: $this->createMock(IDBConnection::class)),
			groups: $this->createMock(IGroupManager::class)
		);

		$object = new ObjectEntity();
		$object->setUuid('vergunning-1');
		$object->setVersion('1.0.3');
		$object->setObject(['titel' => 'Dakkapel', 'status' => 'nieuw']);

		$draft = new DraftVersion();
		$draft->setObjectUuid('vergunning-1');
		$draft->setDraftKey('status-update');
		$draft->setBaseVersion($base);
		$draft->setDelta(['status' => 'in_behandeling', 'titel' => 'Dakkapel']);

		try {
			$promoter->promote(draft: $draft, access: new DraftAccess(object: $object, schema: new Schema(), caller: 'wendy'));
			$this->fail('A draft without a base must not promote over a differing field.');
		} catch (DraftConflictException $conflict) {
			$this->assertSame([['field' => 'status', 'draft' => 'in_behandeling', 'live' => 'nieuw']], $conflict->getConflicts());
		}
	}//end testABlankBaseMakesEveryDifferingFieldAConflict()
}//end class
