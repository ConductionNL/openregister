<?php

/**
 * TransparencyCategoryVocabulary — the TOOI list of Woo information categories.
 *
 * Reads the shipped TOOI vocabulary once and matches a document's category
 * values to it, by URI or by label (case-insensitive). A value that matches
 * no TOOI category is kept as given, without a URI; an unreadable vocabulary
 * leaves the list empty.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The TOOI Woo information categories, and a document's categories matched to them.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyCategoryVocabulary {
	/**
	 * The TOOI vocabulary of Woo information categories.
	 */
	private const CATEGORY_VOCABULARY = __DIR__.'/../../../Resources/Vocabulary/tooi-informatiecategorieen.jsonld';

	/**
	 * The TOOI categories, URI => label, read once.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $tooi = null;

	/**
	 * The categories of a value: TOOI URIs or labels, one or a list.
	 *
	 * @param mixed $value The category field's value.
	 *
	 * @return list<array{label: string, uri: string|null}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function categoriesOf(mixed $value): array {
		$categories = [];
		foreach ((array)$value as $item) {
			if (is_array($item) === true) {
				$item = ($item['resource'] ?? $item['uri'] ?? $item['label'] ?? $item['value'] ?? null);
			}

			if (is_scalar($item) === false || trim((string)$item) === '') {
				continue;
			}

			$categories[] = $this->category(value: trim((string)$item));
		}

		return $categories;
	}//end categoriesOf()

	/**
	 * One category matched to the TOOI list by URI or label.
	 *
	 * @param string $value A URI or a label.
	 *
	 * @return array{label: string, uri: string|null}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function category(string $value): array {
		foreach ($this->all() as $uri => $label) {
			if ($value === $uri || mb_strtolower($value) === mb_strtolower($label)) {
				return ['label' => $label, 'uri' => $uri];
			}
		}

		return ['label' => $value, 'uri' => null];
	}//end category()

	/**
	 * The TOOI Woo information categories, URI => label.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function all(): array {
		if (self::$tooi !== null) {
			return self::$tooi;
		}

		self::$tooi = [];
		foreach ((self::vocabulary()['@graph'] ?? []) as $concept) {
			$label = self::conceptLabel(concept: $concept);
			if (is_string($label) === true && is_string(($concept['@id'] ?? null)) === true) {
				self::$tooi[$concept['@id']] = $label;
			}
		}

		return self::$tooi;
	}//end all()

	/**
	 * The preferred label of one concept, a plain or a language-tagged value.
	 *
	 * @param mixed $concept The SKOS concept; anything but an array has no label.
	 *
	 * @return mixed The label; anything but a string is skipped.
	 */
	private static function conceptLabel(mixed $concept): mixed {
		$label = ($concept['skos:prefLabel'] ?? $concept['prefLabel'] ?? null);
		if (is_array($label) === false) {
			return $label;
		}

		return ($label['@value'] ?? $label[0]['@value'] ?? $label[0] ?? null);
	}//end conceptLabel()

	/**
	 * The TOOI category vocabulary as decoded JSON-LD, or empty when it cannot be read.
	 *
	 * @return mixed The decoded document.
	 */
	private static function vocabulary(): mixed {
		if (is_readable(self::CATEGORY_VOCABULARY) === false) {
			return [];
		}

		return json_decode((string)file_get_contents(self::CATEGORY_VOCABULARY), true);
	}//end vocabulary()
}//end class
