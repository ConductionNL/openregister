<?php

/**
 * OpenRegister Language Service
 *
 * Request-scoped service that stores the resolved language from the Accept-Language header.
 * Used by RenderObject and SaveObject to determine which translation variant to serve or store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\LanguageServiceInterface;

/**
 * Request-scoped service for language negotiation.
 *
 * Stores the preferred language resolved from the Accept-Language header.
 * The LanguageMiddleware sets this early in the request lifecycle, and
 * RenderObject / SaveObject read it when processing translatable properties.
 *
 * @package OCA\OpenRegister\Service
 */
class LanguageService implements LanguageServiceInterface {

	/**
	 * The preferred language code resolved from the request.
	 *
	 * @var string
	 */
	private string $preferredLanguage = 'nl';

	/**
	 * The full list of accepted languages in priority order.
	 *
	 * @var string[]
	 */
	private array $acceptedLanguages = [];

	/**
	 * Whether the _translations=all query parameter is present.
	 *
	 * @var boolean
	 */
	private bool $returnAll = false;

	/**
	 * Whether a fallback was used (requested language not available).
	 *
	 * @var boolean
	 */
	private bool $fallbackUsed = false;

	/**
	 * Source of the resolved preferred language, for introspection.
	 *
	 * One of `'query'`, `'header'`, or `'default'`. Used by the
	 * `X-Source-Language` response setter (i18n-source-of-truth) and
	 * external diagnostics tooling.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-1
	 */
	private string $requestedSource = 'default';

	/**
	 * Optional BCP-47 target language for write requests, read from the
	 * `X-Translation-Target-Language` header.
	 *
	 * When set, the TranslationHandler treats scalar request bodies as
	 * updates to that target language instead of wrapping under the
	 * register's default language.
	 *
	 * @var string|null
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	private ?string $targetLanguage = null;

	/**
	 * Set the preferred language.
	 *
	 * @param string $language The BCP 47 language code
	 *
	 * @return void
	 */
	#[\Override]
	public function setPreferredLanguage(string $language): void {
		$this->preferredLanguage = $language;
	}//end setPreferredLanguage()

	/**
	 * Get the preferred language.
	 *
	 * @return string The BCP 47 language code
	 */
	#[\Override]
	public function getPreferredLanguage(): string {
		return $this->preferredLanguage;
	}//end getPreferredLanguage()

	/**
	 * Set the full list of accepted languages in priority order.
	 *
	 * @param string[] $languages Array of BCP 47 language codes
	 *
	 * @return void
	 */
	#[\Override]
	public function setAcceptedLanguages(array $languages): void {
		$this->acceptedLanguages = $languages;
	}//end setAcceptedLanguages()

	/**
	 * Get the full list of accepted languages in priority order.
	 *
	 * @return string[] Array of BCP 47 language codes
	 */
	#[\Override]
	public function getAcceptedLanguages(): array {
		return $this->acceptedLanguages;
	}//end getAcceptedLanguages()

	/**
	 * Set whether all translations should be returned.
	 *
	 * @param bool $returnAll True to return all translation variants
	 *
	 * @return void
	 */
	#[\Override]
	public function setReturnAllTranslations(bool $returnAll): void {
		$this->returnAll = $returnAll;
	}//end setReturnAllTranslations()

	/**
	 * Check if all translations should be returned.
	 *
	 * @return bool True if _translations=all was requested
	 *
	 * @spec exclude Trivial boolean getter for the request-scoped returnAll flag; no business logic.
	 */
	#[\Override]
	public function shouldReturnAllTranslations(): bool {
		return $this->returnAll;
	}//end shouldReturnAllTranslations()

	/**
	 * Mark that a fallback language was used.
	 *
	 * @param bool $fallback True if fallback was needed
	 *
	 * @return void
	 */
	#[\Override]
	public function setFallbackUsed(bool $fallback): void {
		$this->fallbackUsed = $fallback;
	}//end setFallbackUsed()

	/**
	 * Check if a fallback language was used.
	 *
	 * @return bool True if the served language differs from the requested one
	 */
	#[\Override]
	public function isFallbackUsed(): bool {
		return $this->fallbackUsed;
	}//end isFallbackUsed()

	/**
	 * Set the source of the resolved preferred language.
	 *
	 * @param string $source One of `'query'`, `'header'`, `'default'`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-1
	 */
	#[\Override]
	public function setRequestedLanguageSource(string $source): void {
		if (in_array($source, ['query', 'header', 'default'], true) === false) {
			return;
		}

		$this->requestedSource = $source;
	}//end setRequestedLanguageSource()

	/**
	 * Get the source of the resolved preferred language.
	 *
	 * @return string One of `'query'`, `'header'`, `'default'`.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-1
	 */
	#[\Override]
	public function getRequestedLanguageSource(): string {
		return $this->requestedSource;
	}//end getRequestedLanguageSource()

	/**
	 * Set the write-side target language for the active request.
	 *
	 * Populated by `LanguageMiddleware::beforeController` when the
	 * `X-Translation-Target-Language` header is present on a
	 * POST/PUT/PATCH. Read by `TranslationHandler::normalizeTranslationsForSave`.
	 *
	 * @param string|null $language BCP-47 tag, or null to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	#[\Override]
	public function setTargetLanguage(?string $language): void {
		if ($language === null || trim($language) === '') {
			$this->targetLanguage = null;
			return;
		}

		$this->targetLanguage = trim($language);
	}//end setTargetLanguage()

	/**
	 * Get the write-side target language for the active request.
	 *
	 * @return string|null BCP-47 tag, or null when not set.
	 *
	 * @spec openspec/changes/i18n-api-language-negotiation/tasks.md#phase-2
	 */
	#[\Override]
	public function getTargetLanguage(): ?string {
		return $this->targetLanguage;
	}//end getTargetLanguage()

	/**
	 * Resolve the best matching language for a register.
	 *
	 * Matches the language a query parameter asked for, then the request's
	 * accepted languages, against a register's available languages,
	 * returning the best match or the register's default language as fallback.
	 *
	 * @param array $registerLanguages Array of language codes from the register
	 *
	 * @return string The best matching language code
	 *
	 * @spec openspec/specs/register-i18n/spec.md#fallback-language-chain (matches accepted languages against a
	 *       register's available languages in priority order, with base-language fallback and register-default
	 *       fallback flagged as fallbackUsed)
	 */
	#[\Override]
	public function resolveLanguageForRegister(array $registerLanguages): string {
		if (empty($registerLanguages) === true) {
			return $this->preferredLanguage;
		}

		$match = ($this->matchQueryLanguage(registerLanguages: $registerLanguages) ?? $this->matchAcceptedLanguage(registerLanguages: $registerLanguages));
		if ($match !== null) {
			return $match;
		}

		// Fall back to register's default language (first in list).
		$this->fallbackUsed = true;
		return $registerLanguages[0];
	}//end resolveLanguageForRegister()

	/**
	 * The language `?_lang=` / `?language=` asked for, when the register offers it.
	 *
	 * The query parameter wins over Accept-Language, so it is tried first, as-is
	 * and then as its lower-cased base language.
	 *
	 * @param array $registerLanguages Array of language codes from the register
	 *
	 * @return string|null The match, or null without a query language the register offers
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	private function matchQueryLanguage(array $registerLanguages): ?string {
		if ($this->requestedSource !== 'query') {
			return null;
		}

		foreach ([$this->preferredLanguage, strtolower(explode('-', $this->preferredLanguage)[0])] as $candidate) {
			if (in_array($candidate, $registerLanguages, true) === true) {
				return $candidate;
			}
		}

		return null;
	}//end matchQueryLanguage()

	/**
	 * The first accepted language a register offers, in priority order.
	 *
	 * Each accepted language is tried as-is, then as its lower-cased base
	 * language (e.g. "en" from "en-US").
	 *
	 * @param array $registerLanguages Array of language codes from the register
	 *
	 * @return string|null The match, or null when none of the accepted languages is offered
	 */
	private function matchAcceptedLanguage(array $registerLanguages): ?string {
		foreach ($this->acceptedLanguages as $accepted) {
			foreach ([$accepted, strtolower(explode('-', $accepted)[0])] as $candidate) {
				if (in_array($candidate, $registerLanguages, true) === true) {
					return $candidate;
				}
			}
		}

		return null;
	}//end matchAcceptedLanguage()

	/**
	 * Parse an Accept-Language header string per RFC 9110.
	 *
	 * Parses the header value into an ordered list of language codes
	 * sorted by quality factor (q-value).
	 *
	 * Example input: "en-US,en;q=0.9,nl;q=0.8"
	 * Example output: ["en-US", "en", "nl"]
	 *
	 * @param string $headerValue The Accept-Language header value
	 *
	 * @return string[] Ordered array of language codes (highest priority first)
	 *
	 * @spec openspec/specs/register-i18n/spec.md#the-api-must-support-language-negotiation-via-accept-language-header (parses the Accept-Language
	 *       header per RFC 9110, ordering language tags by descending q-value then appearance)
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AcceptLanguageHeader is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public static function parseAcceptLanguageHeader(string $headerValue): array {
		return AcceptLanguageHeader::ranked(headerValue: $headerValue);
	}//end parseAcceptLanguageHeader()
}//end class
