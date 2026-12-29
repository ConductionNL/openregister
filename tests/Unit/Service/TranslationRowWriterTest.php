<?php

/**
 * TranslationRowWriter: the projection writes one row per property and language, and prunes the rest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Db\TranslationEdit;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Service\TranslationRowWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Upserted slots carry the translator and source language; rows outside the kept keys are deleted, best effort.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
#[CoversClass(TranslationRowWriter::class)]
#[UsesClass(TranslationSlot::class)]
#[UsesClass(TranslationEdit::class)]
final class TranslationRowWriterTest extends TestCase {

	private function row(string $property, string $language): Translation {
		$row = new Translation();
		$row->setProperty($property);
		$row->setLanguage($language);
		return $row;
	}//end row()

	public function testEverySlotIsUpsertedWithItsTranslatorAndSourceAndItsKeyIsReturned(): void {
		$upserts = [];
		$mapper  = $this->createMock(TranslationMapperInterface::class);
		$mapper->method('upsert')->willReturnCallback(static function (TranslationSlot $slot, TranslationEdit $edit) use (&$upserts) {
			$upserts[] = [$slot->objectUuid, $slot->property, $slot->language, $edit->value, $edit->status, $edit->translator, $edit->sourceLanguage];
			return new Translation();
		});
		$writer = new TranslationRowWriter($mapper, $this->createMock(LoggerInterface::class));

		$keys = $writer->upsertSlots(
			'obj-1',
			[
				'translator' => 'deepl',
				'sources'    => ['title' => 'nl', 'summary' => 'en'],
				'slots'      => ['title' => ['en' => 'House', 'de' => 'Haus'], 'summary' => ['nl' => 'Een huis']],
			]
		);

		$this->assertSame(['title|en', 'title|de', 'summary|nl'], $keys);
		$this->assertSame(
			[
				['obj-1', 'title', 'en', 'House', null, 'deepl', 'nl'],
				['obj-1', 'title', 'de', 'Haus', null, 'deepl', 'nl'],
				['obj-1', 'summary', 'nl', 'Een huis', null, 'deepl', 'en'],
			],
			$upserts
		);
	}//end testEverySlotIsUpsertedWithItsTranslatorAndSourceAndItsKeyIsReturned()

	public function testAPlanWithoutSlotsWritesNothing(): void {
		$mapper = $this->createMock(TranslationMapperInterface::class);
		$mapper->expects($this->never())->method('upsert');

		$keys = (new TranslationRowWriter($mapper, $this->createMock(LoggerInterface::class)))
			->upsertSlots('obj-1', ['translator' => null, 'sources' => [], 'slots' => []]);

		$this->assertSame([], $keys);
	}//end testAPlanWithoutSlotsWritesNothing()

	public function testOnlyRowsOutsideTheKeptKeysAreDeleted(): void {
		$kept    = $this->row('title', 'en');
		$stale   = $this->row('title', 'fr');
		$other   = $this->row('summary', 'en');
		$deleted = [];
		$mapper  = $this->createMock(TranslationMapperInterface::class);
		$mapper->method('findByObject')->with('obj-1')->willReturn([$kept, $stale, $other]);
		$mapper->method('delete')->willReturnCallback(static function (Translation $row) use (&$deleted): Translation {
			$deleted[] = $row;
			return $row;
		});

		(new TranslationRowWriter($mapper, $this->createMock(LoggerInterface::class)))->deleteRowsNotIn('obj-1', ['title|en', 'summary|nl']);

		$this->assertSame([$stale, $other], $deleted);
	}//end testOnlyRowsOutsideTheKeptKeysAreDeleted()

	public function testAFailedDeleteIsLoggedAndTheOthersStillGo(): void {
		$first  = $this->row('title', 'fr');
		$second = $this->row('title', 'de');
		$tried  = [];
		$mapper = $this->createMock(TranslationMapperInterface::class);
		$mapper->method('findByObject')->willReturn([$first, $second]);
		$mapper->method('delete')->willReturnCallback(static function (Translation $row) use (&$tried, $first): Translation {
			$tried[] = $row;
			if ($row === $first) {
				throw new RuntimeException('locked');
			}

			return $row;
		});
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[TranslationProjection] Stale translation row not deleted',
			['uuid' => 'obj-2', 'exception' => 'locked']
		);

		(new TranslationRowWriter($mapper, $logger))->deleteRowsNotIn('obj-2', []);

		$this->assertSame([$first, $second], $tried);
	}//end testAFailedDeleteIsLoggedAndTheOthersStillGo()
}//end class
