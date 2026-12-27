<?php

/**
 * TranslationSlotWriter: slots upserted per property and language with the
 * translator and source language, and stale rows deleted best effort.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Db\TranslationEdit;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Service\TranslationSlotWriter;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\TranslationSlotWriter
 * @uses \OCA\OpenRegister\Db\Translation
 * @uses \OCA\OpenRegister\Db\TranslationEdit
 * @uses \OCA\OpenRegister\Db\TranslationSlot
 */
final class TranslationSlotWriterTest extends TestCase {

	/**
	 * Every slot is upserted with its translator and source language, and its key is returned.
	 *
	 * @return void
	 */
	public function testSlotsAreUpsertedAndTheirKeysReturned(): void {
		$mapper = $this->createMock(TranslationMapperInterface::class);
		$written = [];
		$mapper->method('upsert')->willReturnCallback(
			static function (TranslationSlot $slot, TranslationEdit $edit) use (&$written) {
				$written[] = [$slot->objectUuid, $slot->property, $slot->language, $edit->value, $edit->translator, $edit->sourceLanguage, $edit->status];
				return new Translation();
			}
		);
		$writer = new TranslationSlotWriter(translationMapper: $mapper, logger: $this->createMock(LoggerInterface::class));

		$keys = $writer->write(
			uuid: 'u-1',
			plan: ['slots' => ['title' => ['nl' => 'Titel', 'en' => 'Title']], 'sources' => ['title' => 'nl']],
			translator: 'alice'
		);

		$this->assertSame(['title|nl', 'title|en'], $keys);
		$this->assertSame(
			[['u-1', 'title', 'nl', 'Titel', 'alice', 'nl', null], ['u-1', 'title', 'en', 'Title', 'alice', 'nl', null]],
			$written
		);
	}//end testSlotsAreUpsertedAndTheirKeysReturned()

	/**
	 * Rows outside the kept keys are deleted; a failing delete is logged and the rest go on.
	 *
	 * @return void
	 */
	public function testStaleRowsAreDeletedBestEffort(): void {
		$keep  = $this->row('title', 'nl');
		$stale = $this->row('title', 'de');
		$stuck = $this->row('body', 'en');
		$mapper = $this->createMock(TranslationMapperInterface::class);
		$mapper->method('findByObject')->with('u-1')->willReturn([$keep, $stuck, $stale]);
		$deleted = [];
		$mapper->method('delete')->willReturnCallback(
			static function (Translation $row) use (&$deleted, $stuck) {
				if ($row === $stuck) {
					throw new RuntimeException('locked');
				}

				$deleted[] = $row->getProperty() . '|' . $row->getLanguage();
				return $row;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[TranslationProjection] Stale translation row not deleted', ['uuid' => 'u-1', 'exception' => 'locked']);

		(new TranslationSlotWriter(translationMapper: $mapper, logger: $logger))->deleteRowsNotIn(uuid: 'u-1', keptKeys: ['title|nl']);

		$this->assertSame(['title|de'], $deleted);
	}//end testStaleRowsAreDeletedBestEffort()

	private function row(string $property, string $language): Translation {
		$row = new Translation();
		$row->setProperty($property);
		$row->setLanguage($language);
		return $row;
	}//end row()
}//end class
