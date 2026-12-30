<?php

/**
 * OpenRegister ErrorMessagesDeclaration
 *
 * Checks a property's `x-error-messages` at schema save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use Exception;
use OCA\OpenRegister\Support\NameList;

/**
 * Refuses an `x-error-messages` map the validator could never use.
 *
 * Each key is a validation keyword the object validator can fail on, and each
 * message is a non-empty string or a map from BCP 47 language tags to
 * non-empty strings. A message under a keyword nothing can fail on would never
 * be shown, and saving it would look like it works; so the save refuses it,
 * naming the property and the key.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 */
final class ErrorMessagesDeclaration {

	/**
	 * The property key that holds the messages.
	 */
	public const KEY = 'x-error-messages';

	/**
	 * The keywords a declared message may answer.
	 *
	 * The names are in error-message-keywords.json, beside this class, read through NameList.
	 */
	private const KEYWORDS_FILE = __DIR__ . '/error-message-keywords.json';

	/**
	 * The keywords a declared message may answer, in file order.
	 *
	 * @return list<string> The keywords.
	 *
	 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
	 */
	public static function keywords(): array {
		return NameList::read(file: self::KEYWORDS_FILE);
	}//end keywords()

	/**
	 * Refuse a property whose `x-error-messages` cannot be used.
	 *
	 * Static, like {@see CodedChoiceDeclaration::assert()}, so
	 * `PropertyValidatorHandler::validateProperty()` can call it without taking
	 * a dependency.
	 *
	 * @param array  $property The property definition.
	 * @param string $path     The property's path in the schema.
	 *
	 * @throws Exception Naming the property and the key, when a key or message does not hold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
	 */
	public static function assert(array $property, string $path=''): void {
		if (array_key_exists(self::KEY, $property) === false) {
			return;
		}

		$messages = self::keyedMessages(messages: $property[self::KEY], path: $path);
		foreach ($messages as $keyword => $message) {
			self::assertKeyword(keyword: (string)$keyword, path: $path);
			self::assertMessage(message: $message, where: self::KEY.'.'.$keyword."' at '$path'");
		}
	}//end assert()

	/**
	 * The declared messages, which must be an object keyed by validation keyword.
	 *
	 * @param mixed  $messages The declared messages.
	 * @param string $path     The property's path in the schema.
	 *
	 * @throws Exception Naming the property, when they are not.
	 *
	 * @return array<array-key, mixed> The messages.
	 */
	private static function keyedMessages(mixed $messages, string $path): array {
		if (is_array($messages) === false || ($messages !== [] && array_is_list($messages) === true)) {
			throw new Exception("'".self::KEY."' at '$path' must be an object keyed by validation keyword");
		}

		return $messages;
	}//end keyedMessages()

	/**
	 * Refuse a key that is no validation keyword a message can answer.
	 *
	 * @param string $keyword The declared key.
	 * @param string $path    The property's path in the schema.
	 *
	 * @throws Exception Naming the property and the key.
	 *
	 * @return void
	 */
	private static function assertKeyword(string $keyword, string $path): void {
		if (in_array($keyword, self::keywords(), true) === false) {
			throw new Exception(
				"'".self::KEY."' at '$path' names '$keyword', which is not a validation keyword a message can answer. Use one of: "
				.implode(', ', self::keywords())
			);
		}
	}//end assertKeyword()

	/**
	 * Refuse a message that is neither a non-empty string nor a language map of them.
	 *
	 * @param mixed  $message The declared message.
	 * @param string $where   The key it answers and the property's path, for the refusal.
	 *
	 * @throws Exception Naming the property and the key.
	 *
	 * @return void
	 */
	private static function assertMessage(mixed $message, string $where): void {
		if (is_string($message) === true && trim($message) !== '') {
			return;
		}

		if (self::isLanguageMap(message: $message) === false) {
			throw new Exception("'$where must be a non-empty string or a map from language tags to strings");
		}

		foreach ($message as $language => $text) {
			self::assertTranslation(translation: ['language' => (string)$language, 'text' => $text], where: $where);
		}
	}//end assertMessage()

	/**
	 * Whether a message is a non-empty map keyed by language tag.
	 *
	 * @param mixed $message The declared message.
	 *
	 * @return bool
	 */
	private static function isLanguageMap(mixed $message): bool {
		return is_array($message) === true && $message !== [] && array_is_list($message) === false;
	}//end isLanguageMap()

	/**
	 * Refuse a translation whose tag is not BCP 47 or whose text is empty.
	 *
	 * @param array{language: string, text: mixed} $translation The language tag and the text.
	 * @param string                               $where       The key and path, for the refusal.
	 *
	 * @throws Exception Naming the property and the key.
	 *
	 * @return void
	 */
	private static function assertTranslation(array $translation, string $where): void {
		['language' => $language, 'text' => $text] = $translation;

		if (preg_match(PropertyValidatorHandler::LANGUAGE_TAG_PATTERN, $language) !== 1) {
			throw new Exception("'$where uses '$language', which is not a valid BCP-47 language tag");
		}

		if (is_string($text) === false || trim($text) === '') {
			throw new Exception("'$where must have a non-empty string for '$language'");
		}
	}//end assertTranslation()
}//end class
