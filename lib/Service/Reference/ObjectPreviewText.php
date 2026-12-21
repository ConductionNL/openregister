<?php

/**
 * The title, description and preview properties of a reference card.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

use OCP\IL10N;

/**
 * Reads a card's text out of an object's data (split out of ObjectPreviewFormatter).
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */
final class ObjectPreviewText {
	/**
	 * Internal fields to exclude from preview properties.
	 *
	 * @var string[]
	 */
	private const INTERNAL_FIELDS = [
		'@self',
		'_translationMeta',
		'_schema',
		'_register',
		'_id',
		'_uuid',
		'_created',
		'_updated',
		'_owner',
		'_organisation',
		'id',
		'uuid',
	];

	/**
	 * Maximum number of preview properties to display.
	 *
	 * @var int
	 */
	private const MAX_PREVIEW_PROPERTIES = 4;

	/**
	 * Maximum length for description text.
	 *
	 * @var int
	 */
	private const MAX_DESCRIPTION_LENGTH = 200;


	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translates the untitled fallback.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The declared summary rows as one line (`label: value · ...`), or '' when none are declared or filled.
	 *
	 * @param array<int, array{label: string, value: string}> $rows The declared summary rows of the object; empty when none.
	 *
	 * @return string The summary line.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	public function summaryText(array $rows): string {
		return implode(' · ', array_map(static fn (array $row): string => $row['label'] . ': ' . $row['value'], $rows));
	}//end summaryText()

	/**
	 * The card's rows: the declared summary properties, else the first few the object fills.
	 *
	 * @param array<int, array{label: string, value: string}> $rows       The declared summary rows of the object; empty when none.
	 * @param array<string, mixed>                            $objectData The rendered object.
	 *
	 * @return array<int, array{label: string, value: string}> The rows.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	public function cardProperties(array $rows, array $objectData): array {
		if ($rows !== []) {
			return $rows;
		}

		return $this->extractPreviewProperties(objectData: $objectData);
	}//end cardProperties()

	/**
	 * Extract the display title from object data.
	 *
	 * @param array $objectData The full object data
	 * @param array $selfData The @self metadata
	 *
	 * @return string The object title
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function extractTitle(array $objectData, array $selfData): string {
		// Try @self.name first, then the title property, then the name property.
		foreach ([($selfData['name'] ?? null), ($objectData['title'] ?? null), ($objectData['name'] ?? null)] as $candidate) {
			if ($this->isFilledString(value: $candidate) === true) {
				return $candidate;
			}
		}

		// Fall back to UUID.
		$uuid = $selfData['id'] ?? $objectData['id'] ?? '';
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return $this->l10n->t('Unknown Object');
	}//end extractTitle()

	/**
	 * Extract a description from object data.
	 *
	 * @param array $objectData The full object data
	 *
	 * @return string Truncated description (max 200 chars)
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function extractDescription(array $objectData): string {
		// Try summary first.
		$summary = ($objectData['summary'] ?? null);
		if ($this->isFilledString(value: $summary) === true) {
			return mb_substr($summary, 0, self::MAX_DESCRIPTION_LENGTH);
		}

		// Try description.
		$description = ($objectData['description'] ?? null);
		if ($this->isFilledString(value: $description) === false) {
			return '';
		}

		$desc = mb_substr($description, 0, self::MAX_DESCRIPTION_LENGTH);
		if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
			$desc .= '...';
		}

		return $desc;
	}//end extractDescription()

	/**
	 * Whether a value is a string that `empty()` does not treat as empty.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true non-empty-string $value
	 */
	private function isFilledString(mixed $value): bool {
		return empty($value) === false && is_string($value) === true;
	}//end isFilledString()

	/**
	 * Extract up to 4 preview properties from object data.
	 *
	 * Skips internal fields and non-scalar values.
	 *
	 * @param array $objectData The full object data
	 *
	 * @return array<int, array{label: string, value: string}> Preview properties
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function extractPreviewProperties(array $objectData): array {
		$properties = [];
		$count = 0;

		foreach ($objectData as $key => $value) {
			if ($count >= self::MAX_PREVIEW_PROPERTIES) {
				break;
			}

			$property = $this->previewProperty(key: $key, value: $value);
			if ($property !== null) {
				$properties[] = $property;
				$count++;
			}
		}

		return $properties;
	}//end extractPreviewProperties()

	/**
	 * The preview row for one top-level field, or null when it is not shown.
	 *
	 * Internal fields and fields starting with `_` or `@` are skipped; only
	 * non-empty strings (cut at 100 characters) and numbers are shown.
	 *
	 * @param int|string $key   The field name.
	 * @param mixed      $value The field value.
	 *
	 * @return array{label: string, value: string}|null
	 */
	private function previewProperty(int|string $key, mixed $value): ?array {
		if ($this->isPreviewKey(key: $key) === false) {
			return null;
		}

		$shown = $this->previewValue(value: $value);
		if ($shown === '') {
			return null;
		}

		return ['label' => ucfirst($key), 'value' => $shown];
	}//end previewProperty()

	/**
	 * Whether a field may appear in the preview: not internal, not `_` / `@` prefixed.
	 *
	 * @param int|string $key The field name.
	 *
	 * @return bool
	 */
	private function isPreviewKey(int|string $key): bool {
		if (in_array($key, self::INTERNAL_FIELDS, true) === true) {
			return false;
		}

		return strpos($key, '_') !== 0 && strpos($key, '@') !== 0;
	}//end isPreviewKey()

	/**
	 * The shown text of a field value: a string cut at 100 characters, a
	 * number as text, otherwise '' (not shown; an empty string is not shown either).
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string
	 */
	private function previewValue(mixed $value): string {
		if (is_string($value) === true) {
			return mb_substr($value, 0, 100);
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		return '';
	}//end previewValue()
}//end class
