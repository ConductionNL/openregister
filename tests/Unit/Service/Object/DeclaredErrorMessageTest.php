<?php

/**
 * DeclaredErrorMessageTest: the declared `x-error-messages` text for one Opis error.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-failed-rule-returns-the-declared-message-in-the-request-language
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\DeclaredErrorMessage;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\DeclaredErrorMessage::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeclaredErrorMessageTest extends TestCase {

	/**
	 * The error Opis reports for the data against the schema.
	 *
	 * @param array<string, mixed> $schema The JSON Schema.
	 * @param mixed                $data   The data.
	 *
	 * @return ValidationError The error.
	 */
	private function error(array $schema, mixed $data): ValidationError {
		$result = (new Validator())->validate(
			json_decode((string)json_encode($data)),
			json_decode((string)json_encode($schema))
		);
		$this->assertFalse($result->isValid());

		return $result->error();
	}//end error()

	/**
	 * An object schema with one property carrying the given definition.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private static function withProperty(array $definition): array {
		return ['type' => 'object', 'properties' => ['naam' => $definition]];
	}//end withProperty()

	/**
	 * A message in several languages, for the language fallback cases.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private static function multilingual(): array {
		return self::withProperty(
			[
				'type' => 'string',
				'minLength' => 3,
				'x-error-messages' => ['minLength' => ['de' => 'Zu kurz', 'en' => 'Too short', 'nl' => 'Te kort']],
			]
		);
	}//end multilingual()

	/**
	 * @return array<string, array{0: string|null, 1: string}>
	 */
	public static function languages(): array {
		return [
			'exact language' => ['en', 'Too short'],
			'primary subtag of a regional tag' => ['en-GB', 'Too short'],
			'unknown language falls back to nl' => ['fr', 'Te kort'],
			'no language falls back to nl' => [null, 'Te kort'],
			'empty language falls back to nl' => ['', 'Te kort'],
		];
	}//end languages()

	/**
	 * The request language wins, then its primary subtag, then nl.
	 *
	 * @param string|null $language The request language.
	 * @param string      $expected The message.
	 *
	 * @return void
	 */
	#[DataProvider('languages')]
	public function testLanguageFallbackOrder(?string $language, string $expected): void {
		$error = $this->error(self::multilingual(), ['naam' => 'ab']);

		$this->assertSame($expected, (new DeclaredErrorMessage(language: $language))->forError($error));
	}//end testLanguageFallbackOrder()

	/**
	 * Without the request language or nl, the first declared language answers.
	 *
	 * @return void
	 */
	public function testFirstDeclaredLanguageWhenNeitherRequestNorNlIsDeclared(): void {
		$schema = self::withProperty(
			['type' => 'string', 'minLength' => 3, 'x-error-messages' => ['minLength' => ['de' => 'Zu kurz', 'en' => 'Too short']]]
		);

		$message = (new DeclaredErrorMessage(language: 'fr'))->forError($this->error($schema, ['naam' => 'ab']));

		$this->assertSame('Zu kurz', $message);
	}//end testFirstDeclaredLanguageWhenNeitherRequestNorNlIsDeclared()

	/**
	 * A plain string message is used whatever the language.
	 *
	 * @return void
	 */
	public function testPlainStringMessageIgnoresLanguage(): void {
		$schema = self::withProperty(['type' => 'string', 'minLength' => 3, 'x-error-messages' => ['minLength' => 'Minstens drie tekens']]);

		$message = (new DeclaredErrorMessage(language: 'en'))->forError($this->error($schema, ['naam' => 'ab']));

		$this->assertSame('Minstens drie tekens', $message);
	}//end testPlainStringMessageIgnoresLanguage()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function undeclared(): array {
		return [
			'no x-error-messages' => [['type' => 'string', 'minLength' => 3]],
			'another keyword only' => [['type' => 'string', 'minLength' => 3, 'x-error-messages' => ['pattern' => 'Verkeerd patroon']]],
			'empty language map' => [['type' => 'string', 'minLength' => 3, 'x-error-messages' => ['minLength' => []]]],
			'non-string first entry' => [['type' => 'string', 'minLength' => 3, 'x-error-messages' => ['minLength' => ['de' => 5]]]],
		];
	}//end undeclared()

	/**
	 * Nothing usable declared for the failed keyword answers null, so the caller builds its own message.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return void
	 */
	#[DataProvider('undeclared')]
	public function testNothingDeclaredAnswersNull(array $definition): void {
		$error = $this->error(self::withProperty($definition), ['naam' => 'ab']);

		$this->assertNull((new DeclaredErrorMessage(language: 'nl'))->forError($error));
	}//end testNothingDeclaredAnswersNull()

	/**
	 * The placeholders take the submitted value, the property name and the rule's limit.
	 *
	 * @return void
	 */
	public function testPlaceholdersAreSubstituted(): void {
		$schema = self::withProperty(
			['type' => 'integer', 'maximum' => 10, 'x-error-messages' => ['maximum' => '{property} is {value}, hoogstens {limit}']]
		);

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, ['naam' => 42]));

		$this->assertSame('naam is 42, hoogstens 10', $message);
	}//end testPlaceholdersAreSubstituted()

	/**
	 * A substituted value is never read again, so a value that looks like a placeholder stays literal.
	 *
	 * @return void
	 */
	public function testSubstitutedValueIsNotReplacedAgain(): void {
		$schema = self::withProperty(
			['type' => 'string', 'minLength' => 20, 'x-error-messages' => ['minLength' => 'Gekregen: {value} ({property})']]
		);

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, ['naam' => '{property}']));

		$this->assertSame('Gekregen: {property} (naam)', $message);
	}//end testSubstitutedValueIsNotReplacedAgain()

	/**
	 * A long submitted value is cut to VALUE_LIMIT characters, counting multibyte characters as one.
	 *
	 * @return void
	 */
	public function testLongValueIsCutToTheLimit(): void {
		$schema = self::withProperty(['type' => 'string', 'maxLength' => 5, 'x-error-messages' => ['maxLength' => '{value}']]);
		$value  = str_repeat('é', 150);

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, ['naam' => $value]));

		$this->assertSame(DeclaredErrorMessage::VALUE_LIMIT, mb_strlen((string)$message));
		$this->assertSame(str_repeat('é', DeclaredErrorMessage::VALUE_LIMIT), $message);
	}//end testLongValueIsCutToTheLimit()

	/**
	 * Booleans read as true/false and structured values as unescaped JSON.
	 *
	 * @return void
	 */
	public function testBooleanAndStructuredValuesAreShownAsJson(): void {
		$boolSchema = self::withProperty(['type' => 'string', 'x-error-messages' => ['type' => 'Kreeg {value}']]);
		$listSchema = self::withProperty(['type' => 'string', 'x-error-messages' => ['type' => 'Kreeg {value}']]);

		$bool = (new DeclaredErrorMessage())->forError($this->error($boolSchema, ['naam' => false]));
		$list = (new DeclaredErrorMessage())->forError($this->error($listSchema, ['naam' => ['a/b', 'é']]));

		$this->assertSame('Kreeg false', $bool);
		$this->assertSame('Kreeg ["a/b","é"]', $list);
	}//end testBooleanAndStructuredValuesAreShownAsJson()

	/**
	 * A failure at the root names the property `root`.
	 *
	 * @return void
	 */
	public function testRootFailureNamesRoot(): void {
		$schema = ['type' => 'object', 'x-error-messages' => ['type' => '{property} moet een object zijn']];

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, 'tekst'));

		$this->assertSame('root moet een object zijn', $message);
	}//end testRootFailureNamesRoot()

	/**
	 * A failure inside an array item follows the `properties` and `items` wrappers down to the rule.
	 *
	 * @return void
	 */
	public function testNestedFailureFollowsTheWrappers(): void {
		$schema = self::withProperty(
			[
				'type' => 'array',
				'items' => ['type' => 'string', 'minLength' => 2, 'x-error-messages' => ['minLength' => 'Tag {value} is te kort']],
			]
		);

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, ['naam' => ['ok', 'x']]));

		$this->assertSame('Tag x is te kort', $message);
	}//end testNestedFailureFollowsTheWrappers()

	/**
	 * `required` is reported on the parent; the message is the first missing property's that declares one.
	 *
	 * Opis itself names one missing property per error, so the error is rebuilt with two to read the loop.
	 *
	 * @return void
	 */
	public function testRequiredUsesTheFirstMissingPropertyWithAMessage(): void {
		$schema = [
			'type' => 'object',
			'required' => ['voornaam', 'achternaam'],
			'properties' => [
				'voornaam' => ['type' => 'string'],
				'achternaam' => ['type' => 'string', 'x-error-messages' => ['required' => ['nl' => '{property} is verplicht{value}{limit}']]],
			],
		];
		$real   = $this->error($schema, (object)[]);
		$both   = new ValidationError('required', $real->schema(), $real->data(), $real->message(), ['missing' => ['voornaam', 'achternaam']]);

		$message = (new DeclaredErrorMessage(language: 'nl'))->forError($both);

		$this->assertSame('achternaam is verplicht', $message);
	}//end testRequiredUsesTheFirstMissingPropertyWithAMessage()

	/**
	 * A wrapper error that carries no nested error answers null.
	 *
	 * @return void
	 */
	public function testWrapperWithoutNestedErrorAnswersNull(): void {
		$real  = $this->error(self::withProperty(['type' => 'string', 'x-error-messages' => ['type' => 'x']]), ['naam' => 1]);
		$empty = new ValidationError('properties', $real->schema(), $real->data(), $real->message());

		$this->assertNull((new DeclaredErrorMessage())->forError($empty));
	}//end testWrapperWithoutNestedErrorAnswersNull()

	/**
	 * `required` with no missing property declaring a message answers null.
	 *
	 * @return void
	 */
	public function testRequiredWithoutDeclaredMessageAnswersNull(): void {
		$schema = ['type' => 'object', 'required' => ['voornaam'], 'properties' => ['voornaam' => ['type' => 'string']]];

		$this->assertNull((new DeclaredErrorMessage())->forError($this->error($schema, (object)[])));
	}//end testRequiredWithoutDeclaredMessageAnswersNull()

	/**
	 * A rule whose error carries no limit argument leaves `{limit}` empty.
	 *
	 * @return void
	 */
	public function testLimitIsEmptyWhenTheRuleReportsNone(): void {
		$schema = self::withProperty(['type' => 'string', 'enum' => ['a', 'b'], 'x-error-messages' => ['enum' => 'Kies [{limit}]']]);

		$message = (new DeclaredErrorMessage())->forError($this->error($schema, ['naam' => 'c']));

		$this->assertSame('Kies []', $message);
	}//end testLimitIsEmptyWhenTheRuleReportsNone()
}//end class
