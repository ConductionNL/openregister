<?php

/**
 * TranslatedFieldWriter turns one translatable property's incoming value into
 * the language map that is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\TranslationTargetConflictException;
use OCA\OpenRegister\Service\Object\LanguageKeyedMap;
use OCA\OpenRegister\Service\Object\StoredLanguageMapDecoder;
use OCA\OpenRegister\Service\Object\TranslatedFieldWriter;
use OCA\OpenRegister\Service\Object\TranslationSaveField;
use OCA\OpenRegister\Service\Object\TranslationSaveTarget;
use OCA\OpenRegister\Service\Object\TranslationScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(TranslatedFieldWriter::class)]
#[UsesClass(StoredLanguageMapDecoder::class)]
#[UsesClass(LanguageKeyedMap::class)]
#[UsesClass(TranslationSaveField::class)]
#[UsesClass(TranslationSaveTarget::class)]
#[UsesClass(TranslationScope::class)]
#[UsesClass(TranslationTargetConflictException::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
class TranslatedFieldWriterTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function writer(): TranslatedFieldWriter {
		return new TranslatedFieldWriter(new StoredLanguageMapDecoder(), $this->logger);
	}//end writer()

	public function testTargetForTakesTheRegisterDefaultLanguageAndTheRequestTarget(): void {
		$register = $this->createMock(Register::class);
		$register->method('getDefaultLanguage')->willReturn('en');

		$target = $this->writer()->targetFor(new TranslationScope(schema: new Schema(), register: $register), 'de');

		$this->assertSame('en', $target->defaultLanguage);
		$this->assertSame('de', $target->targetLanguage);
	}//end testTargetForTakesTheRegisterDefaultLanguageAndTheRequestTarget()

	public function testTargetForFallsBackToDutchWithoutARegister(): void {
		$target = $this->writer()->targetFor(new TranslationScope(schema: new Schema()), null);

		$this->assertSame('nl', $target->defaultLanguage);
		$this->assertNull($target->targetLanguage);
	}//end testTargetForFallsBackToDutchWithoutARegister()

	public function testASimpleValueIsWrappedUnderTheTargetLanguageAndKeepsTheStoredLanguages(): void {
		$target = (new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: 'en'))->forProperty(property: 'title');

		$saved = $this->writer()->write('Received', $target, ['nl' => 'Ontvangen'], []);

		$this->assertSame(['nl' => 'Ontvangen', 'en' => 'Received'], $saved);
	}//end testASimpleValueIsWrappedUnderTheTargetLanguageAndKeepsTheStoredLanguages()

	public function testAChangedLanguageMapWithATargetLanguageIsAConflict(): void {
		$target = (new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: 'en'))->forProperty(property: 'title');

		$this->expectException(TranslationTargetConflictException::class);
		$this->writer()->write(['nl' => 'Nieuw', 'en' => 'New'], $target, ['nl' => 'Oud'], []);
	}//end testAChangedLanguageMapWithATargetLanguageIsAConflict()

	public function testTheUnchangedStoredMapPassesEvenWithATargetLanguage(): void {
		$target = (new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: 'en'))->forProperty(property: 'title');
		$stored = ['nl' => 'Oud', 'en' => 'Old'];

		$this->assertSame(['en' => 'Old', 'nl' => 'Oud'], $this->writer()->write(['en' => 'Old', 'nl' => 'Oud'], $target, $stored, []));
	}//end testTheUnchangedStoredMapPassesEvenWithATargetLanguage()

	public function testALanguageMapWithoutTheDefaultLanguageIsSavedWithAWarning(): void {
		$target = (new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: null))->forProperty(property: 'title');
		$this->logger->expects($this->once())->method('warning')
			->with('[TranslationHandler] Translatable property missing default language value', $this->callback(
				static fn (array $context): bool => $context['property'] === 'title' && $context['defaultLanguage'] === 'nl'
			));

		$this->assertSame(['en' => 'Only English'], $this->writer()->write(['en' => 'Only English'], $target, null, []));
	}//end testALanguageMapWithoutTheDefaultLanguageIsSavedWithAWarning()
}//end class
