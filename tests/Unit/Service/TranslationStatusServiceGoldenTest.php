<?php

/**
 * Golden tests for TranslationStatusService: status updates, completeness and search.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Db\Translation\LanguageCoverageCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Db\TranslationFilter;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Service\LanguageGapScan;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\TranslationSearch;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the current observable behaviour of TranslationStatusService.
 */
class TranslationStatusServiceGoldenTest extends TestCase {

	/** @var TranslationMapperInterface&MockObject */
	private TranslationMapperInterface $mapper;

	/** @var TranslationHandler&MockObject */
	private TranslationHandler $handler;

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	private TranslationStatusService $service;

	protected function setUp(): void {
		$this->mapper = $this->createMock(TranslationMapperInterface::class);
		$this->handler = $this->createMock(TranslationHandler::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->service = new TranslationStatusService($this->mapper, $this->handler, $this->session);
	}//end setUp()

	/**
	 * Build a translation row.
	 *
	 * @param string      $uuid   Object uuid.
	 * @param string      $prop   Property.
	 * @param string      $lang   Language.
	 * @param string|null $value  Value.
	 * @param string|null $source Source language.
	 *
	 * @return Translation
	 */
	private function row(string $uuid, string $prop, string $lang, ?string $value, ?string $source = null): Translation {
		$row = new Translation();
		$row->setObjectUuid($uuid);
		$row->setProperty($prop);
		$row->setLanguage($lang);
		$row->setValue($value);
		$row->setSourceLanguage($source);
		return $row;
	}//end row()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#invalid-status-or-missing-slot-is-rejected
	 *
	 * @return void
	 */
	public function testSetStatusRejectsUnknownStatusBeforeLookup(): void {
		$this->mapper->expects($this->never())->method('findOne');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'Invalid translation status "bogus"; expected one of: ' . implode(', ', Translation::ALL_STATUSES)
		);
		$this->service->setStatus(new TranslationSlot('u1', 'title', 'en'), 'bogus');
	}//end testSetStatusRejectsUnknownStatusBeforeLookup()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#invalid-status-or-missing-slot-is-rejected
	 *
	 * @return void
	 */
	public function testSetStatusRejectsMissingSlot(): void {
		$this->mapper->method('findOne')->willReturn(null);
		$this->mapper->expects($this->never())->method('upsert');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage(
			'No translation slot for object=u1 property=title language=en — set a value before promoting status.'
		);
		$this->service->setStatus(new TranslationSlot('u1', 'title', 'en'), Translation::STATUS_APPROVED);
	}//end testSetStatusRejectsMissingSlot()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-promote-a-translation-slot-s-status
	 * @spec openspec/specs/register-i18n/spec.md#scenario-mark-translation-as-approved
	 */
	public function testSetStatusUpsertsExistingValueWithSessionTranslator(): void {
		$existing = $this->row('u1', 'title', 'en', 'Hello');
		$saved = $this->row('u1', 'title', 'en', 'Hello');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);
		$this->mapper->expects($this->once())->method('findOne')->with($this->equalTo(new TranslationSlot('u1', 'title', 'en')))->willReturn($existing);
		$this->mapper->expects($this->once())->method('upsert')
			->with($this->equalTo(new TranslationSlot('u1', 'title', 'en')), $this->equalTo(new TranslationEdit('Hello', Translation::STATUS_APPROVED, 'alice')))
			->willReturn($saved);

		$this->assertSame($saved, $this->service->setStatus(new TranslationSlot('u1', 'title', 'en'), Translation::STATUS_APPROVED));
	}//end testSetStatusUpsertsExistingValueWithSessionTranslator()

	public function testSetStatusWithoutUserPassesNullTranslator(): void {
		$existing = $this->row('u1', 'title', 'en', 'Hello');
		$this->session->method('getUser')->willReturn(null);
		$this->mapper->method('findOne')->willReturn($existing);
		$this->mapper->expects($this->once())->method('upsert')
			->with($this->equalTo(new TranslationSlot('u1', 'title', 'en')), $this->equalTo(new TranslationEdit('Hello', Translation::STATUS_DRAFT, null)))
			->willReturn($existing);

		$this->service->setStatus(new TranslationSlot('u1', 'title', 'en'), Translation::STATUS_DRAFT);
	}//end testSetStatusWithoutUserPassesNullTranslator()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-per-object-completeness-ratio-per-language
	 */
	public function testCompletenessEmptyWhenNoTranslatableProperties(): void {
		$this->handler->method('getTranslatableProperties')->willReturn([]);
		$this->mapper->expects($this->never())->method('getCompletenessByObject');
		$this->assertSame([], $this->service->completenessForObject('u1', new Schema()));
	}//end testCompletenessEmptyWhenNoTranslatableProperties()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-per-object-completeness-ratio-per-language
	 */
	public function testCompletenessRatiosCapAndRound(): void {
		$this->handler->method('getTranslatableProperties')->willReturn(['a', 'b', 'c']);
		$this->mapper->method('getCompletenessByObject')->with('u1')->willReturn(['nl' => 3, 'en' => 1, 'de' => 5]);

		$this->assertSame(
			[
				'nl' => ['translated' => 3, 'total' => 3, 'ratio' => 1.0],
				'en' => ['translated' => 1, 'total' => 3, 'ratio' => 0.33],
				'de' => ['translated' => 5, 'total' => 3, 'ratio' => 1.0],
			],
			$this->service->completenessForObject('u1', new Schema())
		);
	}//end testCompletenessRatiosCapAndRound()

	/**
	 * Only the translatable properties count: five properties, three translatable, so the total is three.
	 *
	 * Uses the real TranslationHandler, so a non-translatable property counted into
	 * the total would lower every ratio.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-completeness-excludes-non-translatable-properties
	 *
	 * @return void
	 */
	public function testCompletenessCountsOnlyTheTranslatableProperties(): void {
		$schema = new Schema();
		$schema->setProperties([
			'titel' => ['type' => 'string', 'translatable' => true],
			'omschrijving' => ['type' => 'string', 'translatable' => true],
			'toelichting' => ['type' => 'string', 'translatable' => true],
			'zaaknummer' => ['type' => 'string'],
			'bedrag' => ['type' => 'number', 'translatable' => false],
		]);
		$service = new TranslationStatusService(
			$this->mapper,
			new TranslationHandler($this->createMock(RequestLanguagesInterface::class), $this->createMock(LoggerInterface::class)),
			$this->session
		);
		$this->mapper->method('getCompletenessByObject')->with('u1')->willReturn(['nl' => 3, 'en' => 2]);

		$this->assertSame(
			[
				'nl' => ['translated' => 3, 'total' => 3, 'ratio' => 1.0],
				'en' => ['translated' => 2, 'total' => 3, 'ratio' => 0.67],
			],
			$service->completenessForObject('u1', $schema)
		);
	}//end testCompletenessCountsOnlyTheTranslatableProperties()

	/**
	 * Four translatable properties and three register languages: every property in Dutch, three in English, one in German.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-object-level-translation-completeness
	 *
	 * @return void
	 */
	public function testObjectCompletenessIsAShareOfTheTranslatablePropertiesPerLanguage(): void {
		$this->handler->method('getTranslatableProperties')->willReturn(['naam', 'omschrijving', 'titel', 'toelichting']);
		$this->mapper->method('getCompletenessByObject')->with('u1')->willReturn(['nl' => 4, 'en' => 3, 'de' => 1]);

		$completeness = $this->service->completenessForObject('u1', new Schema());

		$percentages = array_map(fn (array $entry): int => (int) round($entry['ratio'] * 100), $completeness);
		$this->assertSame(['nl' => 100, 'en' => 75, 'de' => 25], $percentages);
	}//end testObjectCompletenessIsAShareOfTheTranslatablePropertiesPerLanguage()

	/**
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testCompletenessOfManyObjectsEqualsTheAnswerPerObject(): void {
		$this->handler->method('getTranslatableProperties')->willReturn(['a', 'b', 'c']);
		$this->mapper->expects($this->once())->method('getCompletenessByObjects')->with(['u1', 'u2', 'u3'])
			->willReturn(['u1' => ['nl' => 3, 'en' => 1], 'u3' => ['de' => 5]]);
		$this->mapper->method('getCompletenessByObject')->willReturnMap([['u1', ['nl' => 3, 'en' => 1]], ['u2', []], ['u3', ['de' => 5]]]);

		$batch = $this->service->completenessForObjects(['u1', 'u2', 'u3'], new Schema());

		$this->assertSame(['u1', 'u2', 'u3'], array_keys($batch));
		foreach (['u1', 'u2', 'u3'] as $uuid) {
			$this->assertSame($this->service->completenessForObject($uuid, new Schema()), $batch[$uuid], $uuid);
		}
	}//end testCompletenessOfManyObjectsEqualsTheAnswerPerObject()

	/**
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testCompletenessOfManyObjectsAsksNothingWithoutTranslatableProperties(): void {
		$this->handler->method('getTranslatableProperties')->willReturn([]);
		$this->mapper->expects($this->never())->method('getCompletenessByObjects');
		$this->assertSame(['u1' => [], 'u2' => []], $this->service->completenessForObjects(['u1', 'u2'], new Schema()));
	}//end testCompletenessOfManyObjectsAsksNothingWithoutTranslatableProperties()

	/**
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function testCompletenessOfNoObjectsAsksNothing(): void {
		$this->handler->method('getTranslatableProperties')->willReturn(['a']);
		$this->mapper->expects($this->never())->method('getCompletenessByObjects');
		$this->assertSame([], $this->service->completenessForObjects([], new Schema()));
	}//end testCompletenessOfNoObjectsAsksNothing()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-search-and-missing-language-discovery
	 */
	public function testSearchForwardsEveryFilterAndSerialises(): void {
		$rows = [$this->row('u1', 'title', 'en', 'Hi', 'nl')];
		$this->mapper->expects($this->once())->method('search')
			->with($this->equalTo(new TranslationFilter('en', 'draft', 'u1', 'nl')), 'q', 5, true)
			->willReturn($rows);

		$this->assertSame(
			[$rows[0]->jsonSerialize()],
			$this->service->search(new TranslationSearch(new TranslationFilter('en', 'draft', 'u1', 'nl'), 'q', 5, true))
		);
	}//end testSearchForwardsEveryFilterAndSerialises()

	public function testSearchDefaults(): void {
		$this->mapper->expects($this->once())->method('search')
			->with($this->equalTo(new TranslationFilter()), null, 100, false)
			->willReturn([]);
		$this->assertSame([], $this->service->search(new TranslationSearch()));
	}//end testSearchDefaults()

	public function testSearchWithSourceValuesResolvesAndCaches(): void {
		$a = $this->row('u1', 'title', 'en', 'Hi', 'nl');
		$b = $this->row('u1', 'title', 'de', 'Hallo', 'nl');
		$c = $this->row('u2', 'body', 'en', 'Text', '');
		$d = $this->row('u3', 'body', 'en', 'Gone', 'fr');
		$this->mapper->expects($this->once())->method('search')
			->with($this->equalTo(new TranslationFilter('en', null, null, 'nl')), 'q', 7, true)
			->willReturn([$a, $b, $c, $d]);
		$this->mapper->expects($this->exactly(2))->method('findOne')
			->willReturnCallback(
				function (TranslationSlot $slot) {
					[$uuid, $prop, $lang] = [$slot->objectUuid, $slot->property, $slot->language];
					if ($uuid === 'u1') {
						$this->assertSame(['title', 'nl'], [$prop, $lang]);
						return $this->row('u1', 'title', 'nl', 'Hoi');
					}

					$this->assertSame(['u3', 'body', 'fr'], [$uuid, $prop, $lang]);
					return null;
				}
			);

		$result = $this->service->searchWithSourceValues(new TranslationSearch(new TranslationFilter('en', null, null, 'nl'), 'q', 7, true));

		$expected = [
			$a->jsonSerialize() + ['sourceValue' => 'Hoi'],
			$b->jsonSerialize() + ['sourceValue' => 'Hoi'],
			$c->jsonSerialize() + ['sourceValue' => null],
			$d->jsonSerialize() + ['sourceValue' => null],
		];
		$this->assertSame($expected, $result);
	}//end testSearchWithSourceValuesResolvesAndCaches()

	public function testSearchWithSourceValuesRetriesNullLookups(): void {
		$a = $this->row('u3', 'body', 'en', 'One', 'fr');
		$b = $this->row('u3', 'body', 'de', 'Two', 'fr');
		$this->mapper->method('search')->willReturn([$a, $b]);
		// A null source value is not cached (isset), so the lookup repeats.
		$this->mapper->expects($this->exactly(2))->method('findOne')->willReturn(null);

		$result = $this->service->searchWithSourceValues(new TranslationSearch());
		$this->assertNull($result[0]['sourceValue']);
		$this->assertNull($result[1]['sourceValue']);
	}//end testSearchWithSourceValuesRetriesNullLookups()

	/**
	 * @spec openspec/specs/register-i18n/spec.md#scenario-search-and-missing-language-discovery
	 */
	public function testFindObjectsMissingLanguageUsesTranslatableProperties(): void {
		$schema = new Schema();
		$this->handler->method('getTranslatableProperties')->with($schema)->willReturn(['title']);
		$this->mapper->expects($this->once())->method('findObjectsMissingLanguage')
			->with($this->equalTo(new LanguageCoverageCheck('en', ['title'], ['u1', 'u2'])))
			->willReturn(['u2']);
		$this->assertSame(['u2'], $this->service->findObjectsMissingLanguage($schema, new LanguageGapScan('en', ['u1', 'u2'])));
	}//end testFindObjectsMissingLanguageUsesTranslatableProperties()
}//end class
