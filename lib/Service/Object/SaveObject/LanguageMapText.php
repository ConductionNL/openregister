<?php

/**
 * OpenRegister LanguageMapText
 *
 * The one string a translatable property's language map denormalises to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\LanguageKeyedMap;

/**
 * A language map, read for its first filled value.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class LanguageMapText {

	/**
	 * Constructor.
	 *
	 * @param array $value The language map, keyed by language tag.
	 */
	public function __construct(
		private array $value,
	) {
	}//end __construct()

	/**
	 * Whether every key is a BCP 47 language tag, as LanguageKeyedMap decides
	 * it for TranslationHandler too.
	 *
	 * @return bool True when the array is keyed by language tags.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function isLanguageKeyed(): bool {
		return (new LanguageKeyedMap(value: $this->value))->isLanguageKeyed();
	}//end isLanguageKeyed()

	/**
	 * The first filled value, in the order the author declared the languages.
	 *
	 * @return string|null The value, or null for a nested map or when every language is empty.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function firstValue(): ?string {
		// A nested map is not a language value: leave it all to json_encode.
		foreach ($this->value as $entry) {
			if (is_scalar($entry) === false) {
				return null;
			}

			if (trim((string)$entry) !== '') {
				return (string)$entry;
			}
		}

		// All languages empty is no name; `{"nl":""}` must not reach the page.
		return null;
	}//end firstValue()

	/**
	 * The array as metadata text: a language map's first filled value, any other array as JSON.
	 *
	 * A translatable property holds a LANGUAGE MAP, not a value: it is resolved
	 * to one string before json_encode turns it into markup a person then reads
	 * on the page. An array that is not a language map, or one whose languages
	 * are all empty, falls through to json_encode as before.
	 *
	 * 🔴 WITHOUT THIS, A TRANSLATABLE NAME FIELD IS SHOWN TO USERS AS RAW JSON.
	 *
	 * A property marked `translatable: true` stores `{"nl": "…", "en": "…"}`.
	 * `MetadataHydrationHandler::metadataText()` must return a string, and it used to satisfy
	 * that by `json_encode`-ing whatever array it was handed. So a schema whose
	 * `objectNameField` names a translatable property stored the literal
	 * `{"nl":"Rijkswaterstaat - Onderhoudscontract software 2026"}` in
	 * `@self.name` — and every detail page renders `@self.name` as its
	 * headline. Observed on pipelinq's lead page; `lead.title` is
	 * `translatable: true` and is the `objectNameField`, and dossiq's
	 * `case.title` is not translatable, which is exactly why its header reads
	 * clean on the same component.
	 *
	 * WHICH LANGUAGE THIS PICKS, and why it is not a locale decision.
	 * `@self.name` is a DENORMALISED display and search string written once at
	 * save time, when there is no reader and so no locale to honour — under
	 * `occ` there is not even a request. The authoritative value stays in the
	 * property, and per-request resolution belongs to
	 * {@see \OCA\OpenRegister\Service\Object\TranslationHandler::resolveTranslationsForRender()},
	 * which reads the register's language list and the caller's Accept-Language.
	 * So this deliberately bakes in NO language: it takes the FIRST key the
	 * author declared, which is exact for the single-language maps that are
	 * the common case and a defensible source-language convention otherwise.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function metadataText(): string {
		$first = null;
		if ($this->isLanguageKeyed() === true) {
			$first = $this->firstValue();
		}

		return $first ?? json_encode($this->value, JSON_THROW_ON_ERROR);
	}//end metadataText()
}//end class
