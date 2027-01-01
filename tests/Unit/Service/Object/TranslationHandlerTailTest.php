<?php

/**
 * TranslationHandler tests for the save-side target language and the depth cap
 * on unwrapping a language map that earlier saves nested.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationScope;
use OCA\OpenRegister\Db\Register\RegisterLanguages;
use OCA\OpenRegister\Service\Object\LanguageKeyedMap;
use OCA\OpenRegister\Service\Object\TranslationSaveTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The target language a save writes, and a nesting deeper than the unwrap cap.
 */
#[CoversClass(TranslationHandler::class)]
#[UsesClass(TranslationScope::class)]
#[UsesClass(TranslationSaveTarget::class)]
#[UsesClass(LanguageKeyedMap::class)]
#[UsesClass(Schema::class)]
#[UsesClass(RegisterLanguages::class)]
#[UsesClass(Register::class)]
#[UsesClass(LanguageService::class)]
final class TranslationHandlerTailTest extends TestCase {

	public function testTargetLanguageIsTheOneTheRequestNamed(): void {
		$languages = new LanguageService();
		$languages->setTargetLanguage('en');

		$this->assertSame('en', (new TranslationHandler($languages, new NullLogger()))->targetLanguage());
		$this->assertNull((new TranslationHandler(new LanguageService(), new NullLogger()))->targetLanguage());
	}//end testTargetLanguageIsTheOneTheRequestNamed()

	public function testUnwrappingStopsAfterEightLevels(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string', 'translatable' => true]]);
		$register = new Register();
		$register->setLanguages(['nl', 'en']);

		// Ten levels of {"nl": "<json of the level below>"} around "X".
		$levels = ['X'];
		for ($i = 1; $i <= 10; $i++) {
			$levels[$i] = ['nl' => json_encode($levels[$i - 1])];
		}

		$handler = new TranslationHandler(new LanguageService(), new NullLogger());
		$saved   = $handler->normalizeTranslationsForSave(
			objectData: ['title' => $levels[10]],
			scope: new TranslationScope($schema, $register)
		);

		// Eight unwraps of the ten-deep value leave level two: the cap holds.
		$this->assertSame(['nl' => json_encode($levels[1])], $saved['title']);
	}//end testUnwrappingStopsAfterEightLevels()
}//end class
