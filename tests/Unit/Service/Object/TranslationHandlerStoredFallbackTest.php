<?php

/**
 * A save that writes back the value a reader was shown, when the stored map has none of the reader's languages.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Register\RegisterLanguages;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\LanguageKeyedMap;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationSaveTarget;
use OCA\OpenRegister\Service\Object\TranslationScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * readValue's fall back to the stored map's first variant (legacy data in a language outside the chain).
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */
#[CoversClass(TranslationHandler::class)]
#[UsesClass(TranslationScope::class)]
#[UsesClass(TranslationSaveTarget::class)]
#[UsesClass(LanguageKeyedMap::class)]
#[UsesClass(Schema::class)]
#[UsesClass(RegisterLanguages::class)]
#[UsesClass(Register::class)]
#[UsesClass(LanguageService::class)]
final class TranslationHandlerStoredFallbackTest extends TestCase {

	/**
	 * The reader saw the first stored variant (German, outside nl/en): writing it back keeps the stored map.
	 *
	 * @return void
	 */
	public function testShownFirstVariantWrittenBackKeepsTheStoredMap(): void {
		$saved = $this->save(stored: ['de' => 'Hallo', 'fr' => 'Bonjour'], value: 'Hallo');

		$this->assertSame(['de' => 'Hallo', 'fr' => 'Bonjour'], $saved);
	}//end testShownFirstVariantWrittenBackKeepsTheStoredMap()

	/**
	 * A value that is not the first variant is a new default-language value next to the stored ones.
	 *
	 * @return void
	 */
	public function testOtherValueIsWrittenUnderTheDefaultLanguage(): void {
		$saved = $this->save(stored: ['de' => 'Hallo', 'fr' => 'Bonjour'], value: 'Bonjour');

		$this->assertSame(['de' => 'Hallo', 'fr' => 'Bonjour', 'nl' => 'Bonjour'], $saved);
	}//end testOtherValueIsWrittenUnderTheDefaultLanguage()

	/**
	 * A stored first variant of false reads as nothing shown, so even an empty string is a new value.
	 *
	 * @return void
	 */
	public function testFalseFirstVariantReadsAsNothingShown(): void {
		$saved = $this->save(stored: ['de' => false], value: '');

		$this->assertSame(['de' => false, 'nl' => ''], $saved);
	}//end testFalseFirstVariantReadsAsNothingShown()

	/**
	 * Save one translatable title against a stored map, with no target language.
	 *
	 * @param array  $stored The stored language map.
	 * @param string $value  The submitted plain value.
	 *
	 * @return mixed The title as it will be saved.
	 */
	private function save(array $stored, string $value): mixed {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string', 'translatable' => true]]);
		$register = new Register();
		$register->setLanguages(['nl', 'en']);

		$handler = new TranslationHandler(new LanguageService(), new NullLogger());
		$saved   = $handler->normalizeTranslationsForSave(
			objectData: ['title' => $value],
			scope: new TranslationScope($schema, $register),
			stored: ['title' => $stored]
		);

		return $saved['title'];
	}//end save()
}//end class
