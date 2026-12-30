<?php

/**
 * OpenRegister ResultMessage
 *
 * The message of a validation result, in a language, with its placeholders filled in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * Picks and fills in the message of a result (REQ-SHV-007).
 *
 * The shape's sh:message in the request language wins, else the Dutch one,
 * else the English one, else an untagged or any other one; without any the
 * message is generated in the style of ValidationErrorMessages. The
 * placeholders {$value}, {$path} and {$focusNode} (also written with ?) are
 * replaced as plain text: nothing is escaped or interpreted, so markup in a
 * value stays visible text for whoever renders it.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
 */
final class ResultMessage {

	/**
	 * The message in the language, filled in.
	 *
	 * @param ShaclResult $result   The result.
	 * @param string      $language The request language, for example "nl" or "en-GB".
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	public function forLanguage(ShaclResult $result, string $language): string {
		$picked = $this->pick(messages: $result->messages, language: $language);
		if ($picked === null) {
			return $this->generated(result: $result);
		}

		return $this->fill(text: $picked, result: $result);
	}//end forLanguage()

	/**
	 * Every message of the result, filled in, as RDF/PHP literals.
	 *
	 * @param ShaclResult $result The result.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	public function all(ShaclResult $result): array {
		return array_map(
			fn (array $message): array => array_merge($message, ['value' => $this->fill(text: (string)$message['value'], result: $result)]),
			$result->messages
		);
	}//end all()

	/**
	 * The keyword of a component: sh: plus its parameter name, sh:PatternConstraintComponent becomes sh:pattern.
	 *
	 * @param string $component The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	public function keyword(string $component): string {
		$local = substr($component, (strrpos($component, '#') + 1));

		return 'sh:'.lcfirst(str_replace('ConstraintComponent', '', $local));
	}//end keyword()

	/**
	 * The message text in the best language, or null when the shape has none.
	 *
	 * @param list<array<string, string>> $messages The sh:message literals.
	 * @param string                      $language The request language.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	private function pick(array $messages, string $language): ?string {
		$byLanguage = $this->byLanguage(messages: $messages);
		foreach ([strtolower($language), strtolower(explode('-', $language)[0]), 'nl', 'en', ''] as $tag) {
			if (isset($byLanguage[$tag]) === true) {
				return $byLanguage[$tag];
			}
		}

		if ($messages === []) {
			return null;
		}

		return (string)$messages[0]['value'];
	}//end pick()

	/**
	 * The first message text per lower-cased language tag ('' for a message without one).
	 *
	 * @param list<array<string, string>> $messages The sh:message literals.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	private function byLanguage(array $messages): array {
		$texts = [];
		foreach ($messages as $message) {
			$texts[strtolower(($message['lang'] ?? ''))] ??= (string)$message['value'];
		}

		return $texts;
	}//end byLanguage()

	/**
	 * The text with its placeholders replaced as plain text.
	 *
	 * @param string      $text   The message text.
	 * @param ShaclResult $result The result.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	private function fill(string $text, ShaclResult $result): string {
		$values = [
			'value'     => (string)($result->value['value'] ?? ''),
			'path'      => (string)($this->property(result: $result) ?? ''),
			'focusNode' => (string)($result->focusNode['value'] ?? ''),
		];

		$pairs = [];
		foreach ($values as $name => $value) {
			$pairs['{$'.$name.'}'] = $value;
			$pairs['{?'.$name.'}'] = $value;
		}

		return strtr($text, $pairs);
	}//end fill()

	/**
	 * A message for a shape without sh:message.
	 *
	 * @param ShaclResult $result The result.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	private function generated(ShaclResult $result): string {
		$property = $this->property(result: $result);
		$keyword  = $this->keyword(component: $result->component);
		if ($property === null) {
			return 'The object does not satisfy '.$keyword;
		}

		return "Property '".$property."' does not satisfy ".$keyword;
	}//end generated()

	/**
	 * The schema property of the result path: the local name of a predicate path, prefixed by the
	 * JSON pointer of a nested focus node (`adres/postcode`); null for a node result or a complex path.
	 *
	 * @param ShaclResult $result The result.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	public function property(ShaclResult $result): ?string {
		$predicate = ($result->path['predicate'] ?? null);
		if (is_string($predicate) === false) {
			return null;
		}

		$local  = (string)preg_replace('/^.*[#\/]/', '', $predicate);
		$focus  = (string)($result->focusNode['value'] ?? '');
		$marker = strpos($focus, '#/');
		if ($marker === false) {
			return $local;
		}

		return substr($focus, ($marker + 2)).'/'.$local;
	}//end property()
}//end class
