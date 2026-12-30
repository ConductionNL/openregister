<?php

/**
 * Scenario tests for the languages a register offers and the Dutch default.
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
 * The register-i18n scenarios that the Register entity and the TranslationHandler answer on their own.
 */
#[CoversClass(\OCA\OpenRegister\Db\Register::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\TranslationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\LanguageService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
class RegisterLanguageScenarioTest extends TestCase {

	/**
	 * A register with three languages offers those three, the first being the default.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-configure-register-languages
	 * @e2e register-i18n::configure-register-languages
	 *
	 * @return void
	 */
	public function testConfigureRegisterLanguages(): void {
		$register = new Register();
		$register->setLanguages(['nl', 'en', 'de']);

		$this->assertSame(['nl', 'en', 'de'], $register->getLanguages());
		$this->assertSame('nl', $register->getDefaultLanguage());
		foreach (['nl', 'en', 'de'] as $language) {
			$this->assertTrue($register->hasLanguage($language), $language);
		}

		$this->assertFalse($register->hasLanguage('fr'));
	}//end testConfigureRegisterLanguages()

	/**
	 * The default is the first configured language, not always Dutch.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-configure-register-languages
	 * @e2e register-i18n::configure-register-languages
	 *
	 * @return void
	 */
	public function testTheFirstConfiguredLanguageIsTheDefault(): void {
		$register = new Register();
		$register->setLanguages(['en', 'nl']);
		$this->assertSame('en', $register->getDefaultLanguage());
	}//end testTheFirstConfiguredLanguageIsTheDefault()

	/**
	 * A register without languages defaults to Dutch and stores translatable values under nl.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-register-with-no-languages-configured-falls-back-to-dutch
	 * @e2e register-i18n::register-with-no-languages-configured-falls-back-to-dutch
	 *
	 * @return void
	 */
	public function testRegisterWithNoLanguagesConfiguredFallsBackToDutch(): void {
		$schema = new Schema();
		$schema->setProperties(['naam' => ['type' => 'string', 'translatable' => true]]);
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));

		foreach ([null, []] as $languages) {
			$register = new Register();
			$register->setLanguages($languages);
			$this->assertSame('nl', $register->getDefaultLanguage());

			$saved = $handler->normalizeTranslationsForSave(['naam' => 'Paspoort'], new TranslationScope($schema, $register));
			$this->assertSame(['naam' => ['nl' => 'Paspoort']], $saved);
		}
	}//end testRegisterWithNoLanguagesConfiguredFallsBackToDutch()

	/**
	 * Reordering the languages moves the default, and new simple values are stored under it.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-reorder-languages-to-change-default
	 * @e2e register-i18n::reorder-languages-to-change-default
	 *
	 * @return void
	 */
	public function testReorderingTheLanguagesChangesTheDefault(): void {
		$schema = new Schema();
		$schema->setProperties(['naam' => ['type' => 'string', 'translatable' => true]]);
		$handler = new TranslationHandler(new LanguageService(), $this->createMock(LoggerInterface::class));

		$register = new Register();
		$register->setLanguages(['nl', 'en']);
		$this->assertSame('nl', $register->getDefaultLanguage());
		$this->assertSame(['naam' => ['nl' => 'Paspoort']], $handler->normalizeTranslationsForSave(['naam' => 'Paspoort'], new TranslationScope($schema, $register)));

		$register->setLanguages(['en', 'nl']);
		$this->assertSame('en', $register->getDefaultLanguage());
		$this->assertSame(['naam' => ['en' => 'Passport']], $handler->normalizeTranslationsForSave(['naam' => 'Passport'], new TranslationScope($schema, $register)));
	}//end testReorderingTheLanguagesChangesTheDefault()
}//end class
