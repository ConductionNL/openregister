<?php

/**
 * Translates the message of an OpenRegister client-error response into the
 * caller's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IL10N;
use Throwable;

/**
 * Services and listeners refuse a request with an English exception message
 * that a controller hands to the caller as `message` or `error` (openregister#1904).
 * This middleware passes those members of a 4xx JSON response through the
 * app's backend catalogue (`l10n/<lang>.json`), so a Dutch caller reads Dutch.
 *
 * A message the catalogue does not hold stays as it is, so an untranslated
 * refusal reads exactly as before. A message with a `%` is never handed to t()
 * as a key: it was built with sprintf, and t() would run it through vsprintf.
 * A refusal with a value concatenated in matches one of the templates (ErrorMessageTemplates) and is
 * translated with that value as the template's `%s`. Registered right after the problem-details renderer, so
 * (afterController running in reverse order) it acts just before that renderer
 * copies the message into `detail`.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
class ErrorMessageTranslationMiddleware extends Middleware {

	/**
	 * The response members that carry a sentence for the caller.
	 *
	 * @var list<string>
	 */
	private const MESSAGE_MEMBERS = ['message', 'error', 'detail'];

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
	 * Constructor.
	 *
	 * @param IL10N $l10n The app's translator for the current request.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Translate the message members of a client-error JSON response.
	 *
	 * @param mixed    $controller The controller that ran.
	 * @param string   $methodName The method that ran.
	 * @param Response $response   The response.
	 *
	 * @return Response The same response, its messages translated where the catalogue knows them.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The Middleware contract fixes this signature.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		if ($response instanceof JSONResponse === false || self::isClientError(status: $response->getStatus()) === false) {
			return $response;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return $response;
		}

		$translated = $this->translatedBody(data: $data);
		if ($translated !== $data) {
			$response->setData($translated);
		}

		return $response;
	}//end afterController()

	/**
	 * Whether a status is a client error (4xx).
	 *
	 * @param int $status The HTTP status.
	 *
	 * @return bool
	 */
	private static function isClientError(int $status): bool {
		return $status >= 400 && $status < 500;
	}//end isClientError()

	/**
	 * A refusal body with its message members and findings in the caller's language.
	 *
	 * @param array<mixed> $data The response body.
	 *
	 * @return array<mixed> The body, translated where the catalogue knows it.
	 */
	private function translatedBody(array $data): array {
		$original = $data;
		if (is_array($data['errors'] ?? null) === true) {
			$data['errors'] = $this->translatedFindings(errors: $data['errors']);
		}

		$data = $this->translatedFinding(finding: $data);

		return $this->withRebuiltSummary(data: $data, original: $original);
	}//end translatedBody()

	/**
	 * The body with a guard's joined summary rebuilt from its translated findings,
	 * wherever the original body carried that exact summary.
	 *
	 * @param array<mixed> $data     The translated body.
	 * @param array<mixed> $original The body as the controller returned it.
	 *
	 * @return array<mixed>
	 */
	private function withRebuiltSummary(array $data, array $original): array {
		$summary = $this->summaryOf(errors: ($original['errors'] ?? null));
		if ($summary === null) {
			return $data;
		}

		return $this->withSummaryReplaced(
			data: $data,
			swap: ['original' => $original, 'summary' => $summary, 'rebuilt' => $this->summaryOf(errors: ($data['errors'] ?? null))]
		);
	}//end withRebuiltSummary()

	/**
	 * The body with every message member that carried the original summary set to the rebuilt one,
	 * at the top level and inside `errors`.
	 *
	 * @param array<mixed>                                                      $data The translated body.
	 * @param array{original: array<mixed>, summary: string, rebuilt: ?string} $swap The body as the controller returned it,
	 *                                                                              the original joined summary and the summary
	 *                                                                              rebuilt from the translated findings.
	 *
	 * @return array<mixed>
	 */
	private function withSummaryReplaced(array $data, array $swap): array {
		['original' => $original, 'summary' => $summary, 'rebuilt' => $rebuilt] = $swap;
		foreach (self::MESSAGE_MEMBERS as $member) {
			if (($original[$member] ?? null) === $summary) {
				$data[$member] = $rebuilt;
			}

			if (($original['errors'][$member] ?? null) === $summary) {
				$data['errors'][$member] = $rebuilt;
			}
		}

		return $data;
	}//end withSummaryReplaced()

	/**
	 * The `errors` member with its findings' sentences in the caller's language, one level deep.
	 *
	 * A finding (`{property, code, message}`) has its message members translated.
	 * A plain string under any other key than a message member (a guard's
	 * `property => sentence` map) is translated only when it matches one of
	 * ErrorMessageTemplates::all(), so a property name, code or uuid is never
	 * looked up as a key.
	 *
	 * @param array<mixed> $errors The errors member.
	 *
	 * @return array<mixed> The errors, their sentences translated where the catalogue knows them.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-finding-inside-errors-answers-in-the-callers-language-too-req-i18n-be-003
	 */
	private function translatedFindings(array $errors): array {
		foreach ($errors as $key => $entry) {
			$errors[$key] = $this->translatedEntry(key: $key, entry: $entry);
		}

		return $errors;
	}//end translatedFindings()

	/**
	 * One entry of the errors member in the caller's language; anything but a list or sentence stays.
	 *
	 * @param int|string $key   The entry's key.
	 * @param mixed      $entry The entry.
	 *
	 * @return mixed
	 */
	private function translatedEntry(int|string $key, mixed $entry): mixed {
		if (is_array($entry) === true) {
			return $this->translatedArrayEntry(key: $key, entry: $entry);
		}

		if (is_string($entry) === true) {
			return $this->translatedSentence(key: $key, sentence: $entry);
		}

		return $entry;
	}//end translatedEntry()

	/**
	 * A nested findings list (a hook refusal's errors.errors[]) or one finding, translated.
	 *
	 * @param int|string   $key   The entry's key.
	 * @param array<mixed> $entry The entry.
	 *
	 * @return array<mixed>
	 */
	private function translatedArrayEntry(int|string $key, array $entry): array {
		if ($key === 'errors' && array_is_list($entry) === true) {
			// A hook refusal carries its findings one level further down (errors.errors[]).
			return $this->translatedFindings(errors: $entry);
		}

		return $this->translatedFinding(finding: $entry);
	}//end translatedArrayEntry()

	/**
	 * A plain sentence in the errors member: a message member is looked up, any
	 * other key (a property map) only when the sentence matches one of the templates (ErrorMessageTemplates).
	 *
	 * @param int|string $key      The entry's key.
	 * @param string     $sentence The sentence.
	 *
	 * @return string
	 */
	private function translatedSentence(int|string $key, string $sentence): string {
		if (in_array($key, self::MESSAGE_MEMBERS, true) === true) {
			if (self::isMachineCode(member: (string)$key, value: $sentence) === true) {
				return $sentence;
			}

			return $this->translated(message: $sentence);
		}

		return $this->fromTemplateSafely(message: $sentence);
	}//end translatedSentence()

	/**
	 * One finding (`{property, code, message}`) with its message members in the caller's language.
	 *
	 * @param array<mixed> $finding The finding.
	 *
	 * @return array<mixed>
	 */
	private function translatedFinding(array $finding): array {
		foreach (self::MESSAGE_MEMBERS as $member) {
			if (is_string($finding[$member] ?? null) === true && self::isMachineCode(member: $member, value: $finding[$member]) === false) {
				$finding[$member] = $this->translated(message: $finding[$member]);
			}
		}

		return $finding;
	}//end translatedFinding()

	/**
	 * Whether an `error` member carries a machine code (`unknown`, `four-eyes`, `not-locked`) rather than a sentence.
	 *
	 * A code is what a client branches on, so it stays as written even when the catalogue happens to hold the same
	 * word: DeploymentRefusedException answers `{"error": "unknown", "message": "..."}`, and translating the code
	 * turned a Dutch caller's 404 into `{"error": "onbekend"}` (#1904).
	 *
	 * @param string $member The message member.
	 * @param string $value  Its value.
	 *
	 * @return bool True for an all-lower-case code in `error`.
	 */
	private static function isMachineCode(string $member, string $value): bool {
		return $member === 'error' && preg_match('/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/', $value) === 1;
	}//end isMachineCode()

	/**
	 * The summary a guard joins from its findings ("property: message." each, space-separated), or null.
	 *
	 * The findings are the errors member itself when it is a list, else its own
	 * `errors` list (a hook refusal). Null when there are none or one lacks a
	 * string property or message, so no other sentence is ever rebuilt.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-finding-inside-errors-answers-in-the-callers-language-too-req-i18n-be-003
	 */
	private function summaryOf(mixed $errors): ?string {
		$findings = self::findingsOf(errors: $errors);
		if ($findings === null) {
			return null;
		}

		return self::joinedSentences(findings: $findings);
	}//end summaryOf()

	/**
	 * The findings list of an errors member: the member itself when it is a
	 * list, else its own `errors` list; null when there is no non-empty list.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return list<mixed>|null
	 */
	private static function findingsOf(mixed $errors): ?array {
		if (is_array($errors) === false) {
			return null;
		}

		$findings = self::listOf(errors: $errors);
		if (self::isFindingList(findings: $findings) === false) {
			return null;
		}

		return $findings;
	}//end findingsOf()

	/**
	 * The findings of an errors value: the list itself, or its `errors` key.
	 *
	 * @param array<mixed> $errors The errors value.
	 *
	 * @return mixed The candidate findings.
	 */
	private static function listOf(array $errors): mixed {
		if (array_is_list($errors) === true) {
			return $errors;
		}

		return ($errors['errors'] ?? null);
	}//end listOf()

	/**
	 * Whether a value is a non-empty list.
	 *
	 * @param mixed $findings The value.
	 *
	 * @return bool
	 */
	private static function isFindingList(mixed $findings): bool {
		return is_array($findings) === true && $findings !== [] && array_is_list($findings) === true;
	}//end isFindingList()

	/**
	 * The findings joined as "property: message." each, space-separated; null
	 * when one lacks a string property or message.
	 *
	 * @param list<mixed> $findings The findings.
	 *
	 * @return string|null
	 */
	private static function joinedSentences(array $findings): ?string {
		$sentences = [];
		foreach ($findings as $finding) {
			if (is_string($finding['property'] ?? null) === false || is_string($finding['message'] ?? null) === false) {
				return null;
			}

			$sentences[] = $finding['property'] . ': ' . $finding['message'] . '.';
		}

		return implode(' ', $sentences);
	}//end joinedSentences()

	/**
	 * A message built from one of the templates (ErrorMessageTemplates), translated; the message itself when none matches or the translator fails.
	 *
	 * @param string $message The message as built.
	 *
	 * @return string
	 */
	private function fromTemplateSafely(string $message): string {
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
	 */
	private function translated(string $message): string {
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
