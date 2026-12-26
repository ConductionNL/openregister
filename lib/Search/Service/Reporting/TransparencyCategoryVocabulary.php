<?php

/**
 * OpenRegister Woo Category Vocabulary
 *
 * The TOOI information categories a Woo document is filed under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Reads a document's information categories against the TOOI vocabulary.
 *
 * The vocabulary is read once per process; a label or URI that matches a
 * TOOI concept resolves to that concept, anything else keeps its own value.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class TransparencyCategoryVocabulary {
	/**
	 * The TOOI vocabulary of information categories.
	 *
	 * @var string
	 */
	private const CATEGORY_VOCABULARY = __DIR__.'/../../../Resources/Vocabulary/tooi-informatiecategorieen.jsonld';

	/**
	 * The TOOI categories by URI, read once.
	 *
	 * @var array<string, string>|null
	 */
	private static ?array $tooi = null;

	/**
	 * The categories a document's category field names, each resolved against TOOI.
	 *
	 * @param mixed $value The field's value: one value, a list, or a list of objects.
	 *
	 * @return array<int, array{label: string, uri: string|null}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function categories(mixed $value): array {
		$categories = [];
		foreach ((array)$value as $item) {
			$item = $this->itemValue(item: $item);
			if (is_scalar($item) === false || trim((string)$item) === '') {
				continue;
			}

			$categories[] = $this->category(value: trim((string)$item));
		}

		return $categories;
	}//end categories()

	/**
	 * One category: the TOOI concept whose URI or label it matches, else its own value.
	 *
	 * @param string $value A URI or a label.
	 *
	 * @return array{label: string, uri: string|null}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function category(string $value): array {
		foreach ($this->tooi() as $uri => $label) {
			if ($value === $uri || mb_strtolower($value) === mb_strtolower($label)) {
				return ['label' => $label, 'uri' => $uri];
			}
		}

		return ['label' => $value, 'uri' => null];
	}//end category()

	/**
	 * The TOOI categories by URI; empty when the vocabulary cannot be read.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public function tooi(): array {
		if (self::$tooi !== null) {
			return self::$tooi;
		}

		self::$tooi = [];
		foreach (($this->vocabulary()['@graph'] ?? []) as $concept) {
			$label = $this->conceptLabel(concept: $concept);
			if (is_string($label) === true && is_string(($concept['@id'] ?? null)) === true) {
				self::$tooi[$concept['@id']] = $label;
			}
		}

		return self::$tooi;
	}//end tooi()

	/**
	 * The value one entry of the category field carries: an object's resource,
	 * URI, label or value, a plain value as it is.
	 *
	 * @param mixed $item One entry.
	 *
	 * @return mixed
	 */
	private function itemValue(mixed $item): mixed {
		if (is_array($item) === true) {
			return ($item['resource'] ?? $item['uri'] ?? $item['label'] ?? $item['value'] ?? null);
		}

		return $item;
	}//end itemValue()

	/**
	 * The decoded vocabulary, or an empty list when the file cannot be read.
	 *
	 * @return mixed
	 */
	private function vocabulary(): mixed {
		if (is_readable(self::CATEGORY_VOCABULARY) === false) {
			return [];
		}

		return json_decode((string)file_get_contents(self::CATEGORY_VOCABULARY), true);
	}//end vocabulary()

	/**
	 * The preferred label of one concept: a plain string, a tagged value, or the first of a list.
	 *
	 * @param mixed $concept One concept of the vocabulary graph.
	 *
	 * @return mixed The label, or null.
	 */
	private function conceptLabel(mixed $concept): mixed {
		$label = ($concept['skos:prefLabel'] ?? $concept['prefLabel'] ?? null);
		if (is_array($label) === false) {
			return $label;
		}

		return ($label['@value'] ?? $label[0]['@value'] ?? $label[0] ?? null);
	}//end conceptLabel()
}//end class
