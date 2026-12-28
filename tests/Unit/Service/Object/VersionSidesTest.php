<?php

/**
 * A version name resolves to the object data at that version: now, a historical state or a draft.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Service\Object\VersionSides;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\VersionSides
 */
class VersionSidesTest extends TestCase {

	/**
	 * The drafts double.
	 *
	 * @var DraftService&MockObject
	 */
	private DraftService&MockObject $drafts;

	/**
	 * The audit trail double.
	 *
	 * @var AuditReaderInterface&MockObject
	 */
	private AuditReaderInterface&MockObject $history;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->drafts  = $this->createMock(originalClassName: DraftService::class);
		$this->history = $this->createMock(originalClassName: AuditReaderInterface::class);
	}//end setUp()

	/**
	 * The published object `melding-1`, read by `reader`.
	 *
	 * @return DraftAccess The access.
	 */
	private static function access(): DraftAccess {
		$object = new ObjectEntity();
		$object->setUuid('melding-1');
		$object->setObject(['title' => 'Overlast', 'status' => 'nieuw']);

		return new DraftAccess(object: $object, schema: new Schema(), caller: 'reader');
	}//end access()

	/**
	 * The sides under test.
	 *
	 * @return VersionSides The sides.
	 */
	private function sides(): VersionSides {
		return new VersionSides(drafts: $this->drafts, history: $this->history);
	}//end sides()

	/**
	 * `main` and an empty name are the published object as it is now.
	 *
	 * @return void
	 */
	public function testMainIsThePublishedObject(): void {
		$this->history->expects($this->never())->method('revertObjectWith');

		$now = ['id' => 'melding-1', 'title' => 'Overlast', 'status' => 'nieuw'];
		$this->assertSame(expected: $now, actual: $this->sides()->dataAt(access: self::access(), name: 'main'));
		$this->assertSame(expected: $now, actual: $this->sides()->dataAt(access: self::access(), name: ''));
	}//end testMainIsThePublishedObject()

	/**
	 * A semantic version is rebuilt from the audit trail up to that version, without bumping it.
	 *
	 * @return void
	 */
	public function testAVersionNumberIsRebuiltFromTheTrail(): void {
		$then = new ObjectEntity();
		$then->setObject(['title' => 'Eerder']);
		$this->history->expects($this->once())->method('revertObjectWith')
			->with(
				$this->anything(),
				$this->callback(callback: static fn (RevertOptions $options): bool => $options->until === '1.0.1' && $options->overwriteVersion === true)
			)
			->willReturn($then);

		$this->assertSame(expected: 'Eerder', actual: $this->sides()->dataAt(access: self::access(), name: '1.0.1')['title']);
	}//end testAVersionNumberIsRebuiltFromTheTrail()

	/**
	 * A point the trail does not have is no version.
	 *
	 * @return void
	 */
	public function testAMissingHistoricalPointIsNull(): void {
		$this->history->method('revertObjectWith')->willThrowException(new \Exception(message: 'No audit trail entries found'));

		$this->assertNull(actual: $this->sides()->dataAt(access: self::access(), name: '87'));
	}//end testAMissingHistoricalPointIsNull()

	/**
	 * The newest trail entry has nothing after it to undo: it is the object as it is now.
	 *
	 * @return void
	 */
	public function testTheNewestEntryIsTheObjectAsItIsNow(): void {
		$newest = new AuditTrail();
		$newest->setId(245);
		$newest->setVersion('0.0.3');
		$this->history->method('revertObjectWith')->willThrowException(new \Exception(message: 'No audit trail entries found'));
		$this->history->method('findByObjectUntil')->willReturn([$newest]);

		$this->assertSame(expected: 'Overlast', actual: $this->sides()->dataAt(access: self::access(), name: '245')['title']);
		$this->assertSame(expected: 'Overlast', actual: $this->sides()->dataAt(access: self::access(), name: '0.0.3')['title']);
		$this->assertNull(actual: $this->sides()->dataAt(access: self::access(), name: '244'));
	}//end testTheNewestEntryIsTheObjectAsItIsNow()

	/**
	 * Any other name is a draft key: the draft applied to the object, or null when the reader may not see it.
	 *
	 * @return void
	 */
	public function testADraftKeyIsTheDraftAppliedOrNull(): void {
		$draft = new DraftVersion();
		$this->drafts->method('find')->willReturnCallback(
			static function (DraftAccess $access, string $key) use ($draft): ?DraftVersion {
				if ($key === 'update-1') {
					return $draft;
				}

				return null;
			}
		);
		$drafted = ['title' => 'Geluidsoverlast centrum', 'status' => 'in_behandeling'];
		$this->drafts->method('merged')->willReturn($drafted);

		$this->assertSame(expected: $drafted, actual: $this->sides()->dataAt(access: self::access(), name: 'update-1'));
		$this->assertNull(actual: $this->sides()->dataAt(access: self::access(), name: 'someone-elses'));
	}//end testADraftKeyIsTheDraftAppliedOrNull()

	/**
	 * Only digits or a three-part version count as historical.
	 *
	 * @return void
	 */
	public function testWhatCountsAsHistorical(): void {
		$this->assertTrue(condition: VersionSides::isHistorical(name: '87'));
		$this->assertTrue(condition: VersionSides::isHistorical(name: '1.0.4'));
		$this->assertFalse(condition: VersionSides::isHistorical(name: 'update-1'));
		$this->assertFalse(condition: VersionSides::isHistorical(name: '1.0'));
	}//end testWhatCountsAsHistorical()
}//end class
