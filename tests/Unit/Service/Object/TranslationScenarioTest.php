<?php

/**
 * Scenario tests for translated values: saving, language negotiation and the fallback chain.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The translation scenarios the handler and the language service answer together.
 *
 * The Content-Language and X-Content-Language-Fallback headers are set from the service's state by the
 * middleware, which tests/Unit/Middleware/LanguageMiddlewareBehaviourTest.php covers.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\TranslationHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\LanguageService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
class TranslationScenarioTest extends TestCase {

	/**
	 * A register offering the given languages.
	 *
	 * @param array<int, string> $languages The languages.
	 *
	 * @return Register
	 */
	private function register(array $languages): Register {
		$register = new Register();
		$register->setLanguages($languages);
		return $register;
	}//end register()

	/**
	 * A schema with one translatable and one plain property.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties([
			'omschrijving' => ['type' => 'string', 'translatable' => true],
			'naam'         => ['type' => 'string', 'translatable' => true],
			'code'         => ['type' => 'string', 'translatable' => false],
		]);
		return $schema;
	}//end schema()

	/**
	 * Render stored data for a request that sent the given Accept-Language header.
	 *
	 * @param string               $header    The Accept-Language header.
	 * @param Register             $register  The register.
	 * @param array<string, mixed> $data      The stored data.
	 * @param bool                 $returnAll Whether all translations were asked for.
	 *
	 * @return array{0: array<string, mixed>, 1: LanguageService}
	 */
	private function render(string $header, Register $register, array $data, bool $returnAll = false): array {
		$languages = new LanguageService();
		$languages->setAcceptedLanguages(LanguageService::parseAcceptLanguageHeader($header));
		$languages->setReturnAllTranslations($returnAll);
		$handler = new TranslationHandler($languages, $this->createMock(LoggerInterface::class));

		return [$handler->resolveTranslationsForRender($data, new TranslationScope($this->schema(), $register)), $languages];
	}//end render()

	/**
	 * Accept-Language en gives the English text when it exists.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-request-content-in-english
	 * @e2e register-i18n::request-content-in-english
	 *
	 * @return void
	 */
	public function testRequestContentInEnglish(): void {
		$stored = ['omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application']];
		[$rendered, $languages] = $this->render('en', $this->register(['nl', 'en']), $stored);

		$this->assertSame(['omschrijving' => 'Passport application'], $rendered);
		$this->assertFalse($languages->isFallbackUsed());
	}//end testRequestContentInEnglish()

	/**
	 * Without an English text the Dutch one is returned and the fallback is flagged.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-fallback-to-dutch-when-translation-missing
	 * @e2e register-i18n::fallback-to-dutch-when-translation-missing
	 *
	 * @return void
	 */
	public function testFallbackToDutchWhenTranslationMissing(): void {
		[$rendered, $languages] = $this->render('en', $this->register(['nl', 'en']), ['omschrijving' => ['nl' => 'Paspoort aanvragen']]);

		$this->assertSame(['omschrijving' => 'Paspoort aanvragen'], $rendered);
		$this->assertTrue($languages->isFallbackUsed());
	}//end testFallbackToDutchWhenTranslationMissing()

	/**
	 * The quality-sorted list is en-US, en, de, nl and the first language the object has is German.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-accept-language-with-quality-factors
	 * @e2e register-i18n::accept-language-with-quality-factors
	 *
	 * @return void
	 */
	public function testAcceptLanguageWithQualityFactors(): void {
		$header = 'en-US,en;q=0.9,de;q=0.8,nl;q=0.7';
		$this->assertSame(['en-US', 'en', 'de', 'nl'], LanguageService::parseAcceptLanguageHeader($header));

		$register = $this->register(['de', 'nl']);
		[$rendered] = $this->render($header, $register, ['omschrijving' => ['nl' => 'Paspoort aanvragen', 'de' => 'Reisepass beantragen']]);
		$this->assertSame(['omschrijving' => 'Reisepass beantragen'], $rendered);

		$languages = new LanguageService();
		$languages->setAcceptedLanguages(LanguageService::parseAcceptLanguageHeader($header));
		$this->assertSame('de', $languages->resolveLanguageForRegister(['de', 'nl']));
	}//end testAcceptLanguageWithQualityFactors()

	/**
	 * _translations=all returns every language of the property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-request-all-translations-via-query-parameter
	 * @e2e register-i18n::request-all-translations-via-query-parameter
	 *
	 * @return void
	 */
	public function testRequestAllTranslationsViaQueryParameter(): void {
		$stored = ['omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application']];
		[$rendered, $languages] = $this->render('en', $this->register(['nl', 'en']), $stored, returnAll: true);

		$this->assertTrue($languages->shouldReturnAllTranslations());
		$this->assertSame($stored, $rendered);
	}//end testRequestAllTranslationsViaQueryParameter()

	/**
	 * English is missing, so is Dutch, and German is found: the chain runs en, nl, de.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-fallback-chain-resolution-order
	 * @e2e register-i18n::fallback-chain-resolution-order
	 *
	 * @return void
	 */
	public function testFallbackChainResolutionOrder(): void {
		[$rendered, $languages] = $this->render('en', $this->register(['nl', 'en', 'de']), ['naam' => ['de' => 'Reisepass']]);

		$this->assertSame(['naam' => 'Reisepass'], $rendered);
		$this->assertTrue($languages->isFallbackUsed());
	}//end testFallbackChainResolutionOrder()

	/**
	 * A plain string for a translatable property is saved under the register's default language.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-create-object-with-only-default-language
	 * @e2e register-i18n::create-object-with-only-default-language
	 *
	 * @return void
	 */
	public function testCreateObjectWithOnlyDefaultLanguage(): void {
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));
		$saved   = $handler->normalizeTranslationsForSave(['omschrijving' => 'Paspoort aanvragen'], new TranslationScope($this->schema(), $this->register(['nl', 'en'])));

		$this->assertSame(['omschrijving' => ['nl' => 'Paspoort aanvragen']], $saved);
	}//end testCreateObjectWithOnlyDefaultLanguage()

	/**
	 * A language-keyed value on a property that is not translatable is stored as it came.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-non-translatable-property-ignores-language-keys
	 * @e2e register-i18n::non-translatable-property-ignores-language-keys
	 *
	 * @return void
	 */
	public function testNonTranslatablePropertyIgnoresLanguageKeys(): void {
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));
		$saved   = $handler->normalizeTranslationsForSave(['code' => ['nl' => 'ABC123']], new TranslationScope($this->schema(), $this->register(['nl', 'en'])));

		$this->assertSame(['code' => ['nl' => 'ABC123']], $saved);
	}//end testNonTranslatablePropertyIgnoresLanguageKeys()

	/**
	 * A value with both languages is stored as sent.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-create-object-with-multiple-translations
	 *
	 * @return void
	 */
	public function testCreateObjectWithMultipleTranslations(): void {
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));
		$sent    = ['omschrijving' => ['nl' => 'Aanvraag omgevingsvergunning', 'en' => 'Environmental permit application']];

		$saved = $handler->normalizeTranslationsForSave($sent, new TranslationScope($this->schema(), $this->register(['nl', 'en'])));

		$this->assertSame($sent, $saved);
	}//end testCreateObjectWithMultipleTranslations()

	/**
	 * Sending both languages with a changed English text updates English and leaves Dutch as it was.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-update-a-single-language-translation
	 *
	 * @return void
	 */
	public function testUpdateASingleLanguageTranslation(): void {
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));
		$stored  = ['omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application']];
		$sent    = ['omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Apply for passport']];

		$saved = $handler->normalizeTranslationsForSave($sent, new TranslationScope($this->schema(), $this->register(['nl', 'en'])), $stored);

		$this->assertSame('Apply for passport', $saved['omschrijving']['en']);
		$this->assertSame('Paspoort aanvragen', $saved['omschrijving']['nl']);
	}//end testUpdateASingleLanguageTranslation()

	/**
	 * A value without the default language is warned about, and still saved as sent.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-default-language-value-is-required
	 *
	 * @return void
	 */
	public function testDefaultLanguageValueIsRequired(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->atLeastOnce())->method('warning');
		$handler = new TranslationHandler(new LanguageService(), $logger);
		$sent    = ['omschrijving' => ['en' => 'Passport application']];

		$saved = $handler->normalizeTranslationsForSave($sent, new TranslationScope($this->schema(), $this->register(['nl', 'en'])));

		$this->assertSame($sent, $saved);
	}//end testDefaultLanguageValueIsRequired()

	/**
	 * Every row of a list is rendered in the requested language, with the fallback where English is missing.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-list-endpoint-respects-accept-language
	 *
	 * @return void
	 */
	public function testListEndpointRespectsAcceptLanguage(): void {
		$rows = [
			['omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application']],
			['omschrijving' => ['nl' => 'Rijbewijs verlengen', 'en' => 'Renew driving licence']],
			['omschrijving' => ['nl' => 'Verhuizing doorgeven']],
		];

		$rendered = [];
		foreach ($rows as $row) {
			[$rendered[]] = $this->render('en', $this->register(['nl', 'en']), $row);
		}

		$this->assertSame(
			[
				['omschrijving' => 'Passport application'],
				['omschrijving' => 'Renew driving licence'],
				['omschrijving' => 'Verhuizing doorgeven'],
			],
			$rendered
		);
	}//end testListEndpointRespectsAcceptLanguage()
}//end class
