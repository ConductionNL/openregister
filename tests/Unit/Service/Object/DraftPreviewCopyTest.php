<?php

/**
 * Direct tests for DraftService::mergedCopy() and DraftService::heldByLink(): a preview copy carries the live
 * data with the draft's delta laid over it and leaves the live object alone; a link uuid is trimmed and a blank
 * one finds nothing without a query.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and Entity __call use positional args.

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\DraftService::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class DraftPreviewCopyTest extends TestCase {

	/**
	 * A draft carrying a delta.
	 *
	 * @param array|null $delta The delta.
	 *
	 * @return DraftVersion
	 */
	private static function draft(?array $delta): DraftVersion {
		$draft = new DraftVersion();
		$draft->setDelta($delta);

		return $draft;
	}

	/**
	 * A live object.
	 *
	 * @return ObjectEntity
	 */
	private static function live(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('o-1');
		$object->setObject(['title' => 'Live', 'status' => 'open', '@self' => ['id' => 'o-1']]);

		return $object;
	}

	/**
	 * The copy carries the delta over the live data, without @self; the live object keeps its data.
	 *
	 * @return void
	 */
	public function testTheCopyCarriesTheDeltaOverTheLiveData(): void {
		$service = new DraftService($this->createStub(DraftVersionMapper::class), $this->createStub(PermissionCheckInterface::class));
		$live    = self::live();

		$copy = $service->mergedCopy($live, self::draft(['title' => 'Draft', 'summary' => 'new']));

		$this->assertNotSame($live, $copy);
		$this->assertSame(['id' => 'o-1', 'title' => 'Draft', 'status' => 'open', 'summary' => 'new'], $copy->getObject());
		$this->assertSame('o-1', $copy->getUuid());
		$this->assertSame(['id' => 'o-1', 'title' => 'Live', 'status' => 'open', '@self' => ['id' => 'o-1']], $live->getObject());
	}

	/**
	 * A draft without a delta previews the live data.
	 *
	 * @return void
	 */
	public function testADraftWithoutADeltaPreviewsTheLiveData(): void {
		$service = new DraftService($this->createStub(DraftVersionMapper::class), $this->createStub(PermissionCheckInterface::class));

		$this->assertSame(['id' => 'o-1', 'title' => 'Live', 'status' => 'open'], $service->mergedCopy(self::live(), self::draft(null))->getObject());
	}

	/**
	 * A link uuid is trimmed before the lookup.
	 *
	 * @return void
	 */
	public function testALinkUuidIsTrimmed(): void {
		$draft  = self::draft([]);
		$drafts = $this->createMock(DraftVersionMapper::class);
		$drafts->expects($this->once())->method('findByUuid')->with('d-1')->willReturn($draft);

		$this->assertSame($draft, (new DraftService($drafts, $this->createStub(PermissionCheckInterface::class)))->heldByLink("  d-1\n"));
	}

	/**
	 * A blank link uuid finds nothing and asks nothing.
	 *
	 * @return void
	 */
	public function testABlankLinkUuidFindsNothing(): void {
		$drafts = $this->createMock(DraftVersionMapper::class);
		$drafts->expects($this->never())->method('findByUuid');
		$service = new DraftService($drafts, $this->createStub(PermissionCheckInterface::class));

		$this->assertNull($service->heldByLink(''));
		$this->assertNull($service->heldByLink('   '));
	}

	/**
	 * An unknown link uuid finds nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownLinkUuidFindsNothing(): void {
		$drafts = $this->createStub(DraftVersionMapper::class);
		$drafts->method('findByUuid')->willReturn(null);

		$this->assertNull((new DraftService($drafts, $this->createStub(PermissionCheckInterface::class)))->heldByLink('d-9'));
	}
}//end class
