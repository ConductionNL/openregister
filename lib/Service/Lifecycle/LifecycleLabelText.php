<?php

/**
 * Reads a lifecycle text that is either a plain string or a per-language map.
 *
 * An edge-backed transition can carry its `label` (and `description`) as a map
 * of language to text, as a definition object's edge list stores it. The
 * available-actions answer is a list of strings for the reader, so the map is
 * resolved to the reader's language before it is published.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Resolves a string-or-per-language-map lifecycle text to one string.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleLabelText {
	/**
	 * The text for the reader, or '' when the value holds none.
	 *
	 * A string is trimmed and returned. A map answers the reader's language
	 * (`nl_NL` also tries `nl`), then the map's `defaultLocale`, then `en`,
	 * then the first non-empty text it holds. Anything else answers ''.
	 *
	 * @param mixed  $value    The declared value.
	 * @param string $language The reader's language code, '' when unknown.
	 *
	 * @return string The text, trimmed.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function resolve(mixed $value, string $language): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === false) {
			return '';
		}

		$default = ($value['defaultLocale'] ?? null);
		unset($value['defaultLocale']);

		$text = $this->firstCandidate(value: $value, candidates: [$language, explode('_', $language)[0], $default, 'en']);
		if ($text !== '') {
			return $text;
		}

		return $this->firstUsable(texts: $value);
	}//end resolve()

	/**
	 * The first usable text under one of the candidate locales.
	 *
	 * @param array $value      The locale map.
	 * @param array $candidates The locales to try, in order.
	 *
	 * @return string The text, or an empty string.
	 */
	private function firstCandidate(array $value, array $candidates): string {
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === false || $candidate === '') {
				continue;
			}

			$text = $this->usable(text: ($value[$candidate] ?? null));
			if ($text !== '') {
				return $text;
			}
		}

		return '';
	}//end firstCandidate()

	/**
	 * The first usable text of a map, in order.
	 *
	 * @param array $texts The map.
	 *
	 * @return string The text, or an empty string.
	 */
	private function firstUsable(array $texts): string {
		foreach ($texts as $text) {
			$text = $this->usable(text: $text);
			if ($text !== '') {
				return $text;
			}
		}

		return '';
	}//end firstUsable()

	/**
	 * A trimmed string, or '' for anything that is not a non-empty string.
	 *
	 * @param mixed $text The value.
	 *
	 * @return string The text.
	 */
	private function usable(mixed $text): string {
		if (is_string($text) === false) {
			return '';
		}

		return trim($text);
	}//end usable()
}//end class
