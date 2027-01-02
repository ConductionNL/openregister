<?php

/**
 * One refusal message in the caller's language: from the backend catalogue, or from a template with its values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates;
use OCP\IL10N;
use Throwable;

/**
 * Translates one message as ErrorMessageTranslationMiddleware hands it over. A message the catalogue does not
 * hold and no template matches stays as it is; a translator failure never turns a refusal into a server error.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
final class ErrorMessageTranslator {

	/**
	 * The locations the authorization validator splices into its refusals, most
	 * specific first. The bare location `schema` is a catalogue key of its own.
	 *
	 * @var list<string>
	 */
	public const LOCATIONS = [
		"%s, property '%s'",
		"action '%s' in %s",
		"property '%s'",
	];

	/**
	 * A translator over the app's catalogue for the current request.
	 *
	 * @param IL10N $l10n The app's translator.
	 */
	public function __construct(private readonly IL10N $l10n) {
	}//end __construct()

	/**
	 * A message built from one of the templates (ErrorMessageTemplates), translated; the message itself when none matches or the translator fails.
	 *
	 * @param string $message The message as built.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public function fromTemplateSafely(string $message): string {
		try {
			return $this->fromTemplate(message: $message);
		} catch (Throwable) {
			return $message;
		}
	}//end fromTemplateSafely()

	/**
	 * One message in the caller's language, or the message itself when it is no catalogue key.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public function translated(string $message): string {
		if ($message === '') {
			return $message;
		}

		return ($this->catalogueTranslation(message: $message) ?? $this->fromTemplateSafely(message: $message));
	}//end translated()

	/**
	 * A message without placeholders as the catalogue translates it; null when it holds a placeholder
	 * or the catalogue has no other wording for it, so the templates are tried next.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string|null The translation, the message itself when the translator failed, or null.
	 */
	private function catalogueTranslation(string $message): ?string {
		if (str_contains($message, '%') === true) {
			return null;
		}

		try {
			$translated = (string)$this->l10n->t($message);
		} catch (Throwable) {
			// A translator failure never turns a refusal into a server error.
			return $message;
		}

		if ($translated === $message) {
			return null;
		}

		return $translated;
	}//end catalogueTranslation()

	/**
	 * A message built from one of the templates (ErrorMessageTemplates), translated with the values it carries; else the message itself.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string
	 */
	private function fromTemplate(string $message): string {
		foreach (ErrorMessageTemplates::all() as $template) {
			$values = $this->valuesOf(template: $template, message: $message);
			if ($values !== null) {
				return $this->rendered(template: $template, values: $values);
			}
		}

		return $message;
	}//end fromTemplate()

	/**
	 * A template translated with the values read from a message, located first
	 * when the template names a location.
	 *
	 * @param string       $template The matched template.
	 * @param array<mixed> $values   The values read from the message.
	 *
	 * @return string The translated message.
	 */
	private function rendered(string $template, array $values): string {
		if (in_array($template, ErrorMessageTemplates::located(), true) === true) {
			$values = $this->locatedValues(matched: new MatchedErrorTemplate(template: $template, values: $values), depth: 0);
		}

		return (string)$this->l10n->t($template, $values);
	}//end rendered()

	/**
	 * The values a message carries where the template has its `%s`, or null when it is not built from it.
	 *
	 * @param string $template The template.
	 * @param string $message  The message as thrown.
	 *
	 * @return list<string>|null
	 */
	private function valuesOf(string $template, string $message): ?array {
		$pattern = '/^' . str_replace('%s', '(.+?)', preg_quote($template, '/')) . '$/su';
		if (preg_match($pattern, $message, $values) !== 1) {
			return null;
		}

		return array_slice($values, 1);
	}//end valuesOf()

	/**
	 * The values of a located template with every unquoted one read as a location and translated.
	 *
	 * @param MatchedErrorTemplate $matched The template and the values taken from it.
	 * @param int                  $depth   How deep in a nested location this is.
	 *
	 * @return list<string>
	 */
	private function locatedValues(MatchedErrorTemplate $matched, int $depth): array {
		$values = $matched->values;
		foreach ($values as $index => $value) {
			if ($matched->isQuoted(index: $index) === false) {
				$values[$index] = $this->location(value: $value, depth: $depth);
			}
		}

		return $values;
	}//end locatedValues()

	/**
	 * A location the authorization validator spliced in, translated; anything else (a list of names) as it is.
	 *
	 * @param string $value The value.
	 * @param int    $depth How deep in a nested location this is.
	 *
	 * @return string
	 */
	private function location(string $value, int $depth): string {
		if ($value === 'schema') {
			return (string)$this->l10n->t('schema');
		}

		if ($depth >= 4) {
			return $value;
		}

		return $this->templatedLocation(value: $value, depth: $depth);
	}//end location()

	/**
	 * A location that matches one of the validator's location templates, translated with its values; anything else as it is.
	 *
	 * @param string $value The value.
	 * @param int    $depth How deep in a nested location this is.
	 *
	 * @return string
	 */
	private function templatedLocation(string $value, int $depth): string {
		foreach (self::LOCATIONS as $location) {
			$values = $this->valuesOf(template: $location, message: $value);
			if ($values !== null) {
				$matched = new MatchedErrorTemplate(template: $location, values: $values);
				return (string)$this->l10n->t($location, $this->locatedValues(matched: $matched, depth: $depth + 1));
			}
		}

		return $value;
	}//end templatedLocation()
}//end class
