<?php

/**
 * Unit tests for TranslationRows, the sidecar writes of the translation projection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Service\TranslationRows;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationRowsTest extends TestCase {

	/**
	 * @var TranslationMapperInterface&MockObject
	 */
	private TranslationMapperInterface $mapper;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	protected function setUp(): void {
		$this->mapper = $this->createMock(TranslationMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function rows(?string $uid = 'translator-1'): TranslationRows {
		$session = $this->createMock(IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new TranslationRows(translationMapper: $this->mapper, userSession: $session, logger: $this->logger);
	}

	private static function row(string $property, string $language): Translation {
		$row = new Translation();
		$row->setProperty($property);
		$row->setLanguage($language);

		return $row;
	}

	public function testEverySlotIsUpsertedWithItsSourceLanguageAndTranslator(): void {
		$written = [];
		$this->mapper->expects($this->exactly(3))->method('upsert')->willReturnCallback(
			static function (TranslationSlot $slot, TranslationEdit $edit) use (&$written): Translation {
				$written[] = [$slot->objectUuid, $slot->property, $slot->language, $edit->value, $edit->status, $edit->translator, $edit->sourceLanguage];
				return new Translation();
			}
		);

		$keys = $this->rows()->upsert(
			uuid: 'obj-1',
			slots: ['title' => ['nl' => 'Huis', 'en' => 'House'], 'summary' => ['nl' => 'Kort']],
			sources: ['title' => 'nl', 'summary' => 'en']
		);

		$this->assertSame(['title|nl', 'title|en', 'summary|nl'], $keys);
		$this->assertSame(
			[
				['obj-1', 'title', 'nl', 'Huis', null, 'translator-1', 'nl'],
				['obj-1', 'title', 'en', 'House', null, 'translator-1', 'nl'],
				['obj-1', 'summary', 'nl', 'Kort', null, 'translator-1', 'en'],
			],
			$written
		);
	}

	public function testWithoutASignedInUserTheTranslatorIsNull(): void {
		$this->mapper->expects($this->once())->method('upsert')
			->with($this->anything(), $this->callback(static fn (TranslationEdit $edit): bool => $edit->translator === null))
			->willReturn(new Translation());

		$this->rows(uid: null)->upsert(uuid: 'obj-1', slots: ['title' => ['nl' => 'Huis']], sources: ['title' => 'nl']);
	}

	public function testNothingDesiredWritesNothing(): void {
		$this->mapper->expects($this->never())->method('upsert');

		$this->assertSame([], $this->rows()->upsert(uuid: 'obj-1', slots: [], sources: []));
	}

	public function testOnlyRowsThatAreNotKeptAreDeleted(): void {
		$kept  = self::row('title', 'nl');
		$stale = self::row('title', 'de');
		$this->mapper->method('findByObject')->with('obj-1')->willReturn([$kept, $stale]);
		$this->mapper->expects($this->once())->method('delete')->with($this->identicalTo($stale))->willReturn($stale);

		$this->rows()->deleteRowsNotIn(uuid: 'obj-1', keptKeys: ['title|nl']);
	}

	public function testAStaleRowThatCannotBeDeletedIsLoggedAndTheRestGoOn(): void {
		$first  = self::row('title', 'de');
		$second = self::row('title', 'fr');
		$this->mapper->method('findByObject')->willReturn([$first, $second]);
		$this->mapper->expects($this->exactly(2))->method('delete')->willReturnCallback(
			static function (Translation $row) use ($first): Translation {
				if ($row === $first) {
					throw new RuntimeException('deadlock');
				}

				return $row;
			}
		);
		$this->logger->expects($this->once())->method('warning')
			->with('[TranslationProjection] Stale translation row not deleted', ['uuid' => 'obj-1', 'exception' => 'deadlock']);

		$this->rows()->deleteRowsNotIn(uuid: 'obj-1', keptKeys: []);
	}

	public function testPurgeDeletesEveryRowOfTheObject(): void {
		$this->mapper->expects($this->once())->method('deleteByObject')->with('obj-1')->willReturn(3);
		$this->logger->expects($this->never())->method('warning');

		$this->rows()->purge(uuid: 'obj-1');
	}

	public function testAFailedPurgeIsLoggedNotThrown(): void {
		$this->mapper->method('deleteByObject')->willThrowException(new RuntimeException('gone away'));
		$this->logger->expects($this->once())->method('warning')
			->with('[TranslationProjection] purge failed for object obj-1: gone away');

		$this->rows()->purge(uuid: 'obj-1');
	}
}
