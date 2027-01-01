<?php

/**
 * Scenario tests for the translatable flag on schema properties.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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
 * Which properties of a schema the translation handler treats as translatable.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\TranslationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\LanguageService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
class TranslatableFlagTest extends TestCase {

	/**
	 * A handler with a fresh language service.
	 *
	 * @param string $header The Accept-Language header of the request.
	 *
	 * @return TranslationHandler
	 */
	private function handler(string $header='nl'): TranslationHandler {
		$languages = new LanguageService();
		$languages->setAcceptedLanguages(LanguageService::parseAcceptLanguageHeader($header));
		return new TranslationHandler($languages, $this->createMock(LoggerInterface::class));
	}//end handler()

	/**
	 * A schema with the given properties.
	 *
	 * @param array<string, mixed> $properties The property definitions.
	 *
	 * @return Schema
	 */
	private function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end schema()

	/**
	 * Setting translatable on a string property makes it the one translatable property.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-define-a-translatable-property
	 *
	 * @return void
	 */
	public function testASinglePropertyMarkedTranslatableIsReturned(): void {
		$schema = $this->schema(['omschrijving' => ['type' => 'string', 'translatable' => true]]);

		$this->assertSame(['omschrijving'], $this->handler()->getTranslatableProperties($schema));
	}//end testASinglePropertyMarkedTranslatableIsReturned()

	/**
	 * Only the properties marked translatable are returned, in schema order.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-mark-multiple-properties-as-translatable
	 *
	 * @return void
	 */
	public function testOnlyTheMarkedPropertiesAreReturned(): void {
		$schema = $this->schema(
			[
				'naam'         => ['type' => 'string', 'translatable' => true],
				'omschrijving' => ['type' => 'string', 'translatable' => true],
				'categorie'    => ['type' => 'string'],
				'prijs'        => ['type' => 'number', 'translatable' => false],
			]
		);

		$this->assertSame(['naam', 'omschrijving'], $this->handler()->getTranslatableProperties($schema));
	}//end testOnlyTheMarkedPropertiesAreReturned()

	/**
	 * A value that is not exactly true does not count as translatable.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-mark-multiple-properties-as-translatable
	 *
	 * @return void
	 */
	public function testATruthyButNonBooleanFlagDoesNotCount(): void {
		$schema = $this->schema(['naam' => ['type' => 'string', 'translatable' => 'yes']]);

		$this->assertSame([], $this->handler()->getTranslatableProperties($schema));
	}//end testATruthyButNonBooleanFlagDoesNotCount()

	/**
	 * Translation granularity is the top-level property: a flag on a sub-property is ignored.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-translatable-flag-on-nested-object-properties
	 *
	 * @return void
	 */
	public function testOnlyTheTopLevelPropertyCarriesTheFlag(): void {
		$schema = $this->schema(
			[
				'details' => [
					'type'         => 'object',
					'translatable' => true,
					'properties'   => ['titel' => ['type' => 'string', 'translatable' => true]],
				],
				'andere'  => [
					'type'       => 'object',
					'properties' => ['titel' => ['type' => 'string', 'translatable' => true]],
				],
			]
		);

		$this->assertSame(['details'], $this->handler()->getTranslatableProperties($schema));
	}//end testOnlyTheTopLevelPropertyCarriesTheFlag()

	/**
	 * A property without the flag keeps one value whatever the requested language.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-non-translatable-property-remains-unaffected
	 *
	 * @return void
	 */
	public function testAPlainPropertyIsLeftAloneOnRender(): void {
		$register = new Register();
		$register->setLanguages(['nl', 'en']);
		$schema = $this->schema(
			[
				'naam' => ['type' => 'string', 'translatable' => true],
				'code' => ['type' => 'string'],
			]
		);

		$rendered = $this->handler('en')->resolveTranslationsForRender(
			['naam' => ['nl' => 'Boom', 'en' => 'Tree'], 'code' => ['nl' => 'A', 'en' => 'B']],
			new TranslationScope($schema, $register)
		);

		$this->assertSame('Tree', $rendered['naam']);
		$this->assertSame(['nl' => 'A', 'en' => 'B'], $rendered['code']);
	}//end testAPlainPropertyIsLeftAloneOnRender()
}//end class
