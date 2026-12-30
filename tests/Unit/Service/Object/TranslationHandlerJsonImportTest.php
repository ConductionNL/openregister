<?php

declare(strict_types=1);

/**
 * A JSON import row that carries both language variants keeps both on save
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationScope;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Scenario "JSON import with translations": both language variants are stored.
 */
class TranslationHandlerJsonImportTest extends TestCase {
	/**
	 * An imported row with a Dutch and an English value stores both, and leaves the other fields alone.
	 *
	 * @return void
	 */
	public function testAnImportedRowKeepsBothLanguageVariants(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'omschrijving' => ['type' => 'string', 'translatable' => true],
				'code'         => ['type' => 'string'],
			]
		);
		$register = new Register();
		$register->setLanguages(['nl', 'en']);

		$row = [
			'omschrijving' => ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application'],
			'code'         => 'P-1',
		];

		$handler = new TranslationHandler(languageService: new LanguageService(), logger: $this->createMock(originalClassName: LoggerInterface::class));
		$stored  = $handler->normalizeTranslationsForSave(objectData: $row, scope: new TranslationScope(schema: $schema, register: $register));

		$this->assertSame(expected: ['nl' => 'Paspoort aanvragen', 'en' => 'Passport application'], actual: $stored['omschrijving']);
		$this->assertSame(expected: 'P-1', actual: $stored['code']);
	}

	/**
	 * A row that only carries Dutch text, as a plain string, is stored under the register default.
	 *
	 * @return void
	 */
	public function testAPlainImportedStringIsStoredUnderTheDefaultLanguage(): void {
		$schema = new Schema();
		$schema->setProperties(['omschrijving' => ['type' => 'string', 'translatable' => true]]);
		$register = new Register();
		$register->setLanguages(['nl', 'en']);

		$handler = new TranslationHandler(languageService: new LanguageService(), logger: $this->createMock(originalClassName: LoggerInterface::class));
		$stored  = $handler->normalizeTranslationsForSave(objectData: ['omschrijving' => 'Paspoort aanvragen'], scope: new TranslationScope(schema: $schema, register: $register));

		$this->assertSame(expected: ['nl' => 'Paspoort aanvragen'], actual: $stored['omschrijving']);
	}
}
