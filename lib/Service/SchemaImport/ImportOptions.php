<?php

/**
 * OpenRegister Schema Import — ImportOptions value object.
 *
 * Immutable options controlling a standards import: an optional property
 * subset, whether ancestor (inherited) properties are included, and an
 * optional target register. Pure data — no Nextcloud dependencies — so the
 * importers and their unit tests can construct it freely.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * Options for a standards import.
 *
 * @spec openspec/specs/schema-import/spec.md
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
final class ImportOptions {
	/**
	 * The ways a reference can be handled in the reference plan.
	 *
	 * @var array<int, string>
	 */
	public const PLAN_MODES = ['imported', 'bound', 'inline'];
	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = [
		'propertySubset' => [],
		'includeAncestors' => false,
		'targetRegister' => null,
		'include' => [],
		'referencePlan' => [],
		'slug' => null,
		'title' => null,
	];

	/**
	 * Explicit property names to import; empty = all direct properties.
	 *
	 * @var array<int, string>
	 */
	public readonly array $propertySubset;

	/**
	 * When true, inherited (ancestor) properties are also imported.
	 *
	 * @var bool
	 */
	public readonly bool $includeAncestors;

	/**
	 * Register id the resulting schema should be associated with, or null.
	 *
	 * @var int|null
	 */
	public readonly ?int $targetRegister;

	/**
	 * Property names kept in the preview; empty = every mapped property.
	 *
	 * @var array<int, string>
	 */
	public readonly array $include;

	/**
	 * Per reference: `mode` (imported, bound, inline) and, when bound, `schema`.
	 *
	 * @var array<string, array<string, string>>
	 */
	public readonly array $referencePlan;

	/**
	 * Slug the user chose for the schema; null = the proposed one.
	 *
	 * @var string|null
	 */
	public readonly ?string $slug;

	/**
	 * Title the user chose for the schema; null = the source's.
	 *
	 * @var string|null
	 */
	public readonly ?string $title;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name, every one optional: propertySubset, includeAncestors,
	 *                                     targetRegister, include, referencePlan, slug, title.
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->propertySubset = $record['propertySubset'];
		$this->includeAncestors = $record['includeAncestors'];
		$this->targetRegister = $record['targetRegister'];
		$this->include = $record['include'];
		$this->referencePlan = $record['referencePlan'];
		$this->slug = $record['slug'];
		$this->title = $record['title'];
	}//end __construct()

	/**
	 * Build options from a loosely-typed request payload.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return self The constructed options.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public static function fromArray(array $payload): self {
		return new self(record: [
			'propertySubset' => self::subsetFrom(payload: $payload),
			'includeAncestors' => self::includeAncestorsFrom(payload: $payload),
			'targetRegister' => self::targetRegisterFrom(payload: $payload),
			'include' => self::includeFrom(payload: $payload),
			'referencePlan' => self::referencePlanFrom(payload: $payload),
			'slug' => self::textFrom(payload: $payload, key: 'slug'),
			'title' => self::textFrom(payload: $payload, key: 'title'),
		]);
	}//end fromArray()

	/**
	 * The non-empty string property names of the payload's `include`.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return array<int, string> The included property names, in order.
	 */
	private static function includeFrom(array $payload): array {
		return self::nonEmptyStrings(values: self::arrayField(payload: $payload, key: 'include'));
	}//end includeFrom()

	/**
	 * The payload's `referencePlan`: per reference a known `mode` and, when bound, the `schema` slug.
	 *
	 * Entries without a known mode are left out, so the importer sees them as undecided.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return array<string, array<string, string>> The decided references.
	 */
	private static function referencePlanFrom(array $payload): array {
		$plan = [];
		foreach (self::arrayField(payload: $payload, key: 'referencePlan') as $reference => $decision) {
			$entry = self::planEntry(decision: $decision);
			if (is_string($reference) === true && $entry !== null) {
				$plan[$reference] = $entry;
			}
		}

		return $plan;
	}//end referencePlanFrom()

	/**
	 * An array field of the payload, or an empty array when it is absent or not an array.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 * @param string               $key     The field name.
	 *
	 * @return array<int|string, mixed> The field.
	 */
	private static function arrayField(array $payload, string $key): array {
		$value = ($payload[$key] ?? []);
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayField()

	/**
	 * One reference-plan decision, or null when it names no known mode.
	 *
	 * @param mixed $decision The decision from the payload.
	 *
	 * @return array<string, string>|null `mode` and, when given, `schema`.
	 */
	private static function planEntry(mixed $decision): ?array {
		if (is_array($decision) === false || in_array(($decision['mode'] ?? null), self::PLAN_MODES, true) === false) {
			return null;
		}

		$entry  = ['mode' => (string) $decision['mode']];
		$schema = self::textFrom(payload: $decision, key: 'schema');
		if ($schema !== null) {
			$entry['schema'] = $schema;
		}

		return $entry;
	}//end planEntry()

	/**
	 * A trimmed, non-empty string field of the payload, or null.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 * @param string               $key     The field name.
	 *
	 * @return string|null The value.
	 */
	private static function textFrom(array $payload, string $key): ?string {
		if (isset($payload[$key]) === false || is_string($payload[$key]) === false || trim($payload[$key]) === '') {
			return null;
		}

		return trim($payload[$key]);
	}//end textFrom()

	/**
	 * The non-empty string property names of the payload's `propertySubset`.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return array<int, string> The requested property names, in order.
	 */
	private static function subsetFrom(array $payload): array {
		if (isset($payload['propertySubset']) === false || is_array($payload['propertySubset']) === false) {
			return [];
		}

		return self::nonEmptyStrings(values: $payload['propertySubset']);
	}//end subsetFrom()

	/**
	 * The non-empty string members of a list, in order and reindexed.
	 *
	 * @param array<int|string, mixed> $values The candidate values.
	 *
	 * @return array<int, string> The non-empty strings.
	 */
	private static function nonEmptyStrings(array $values): array {
		$strings = [];
		foreach ($values as $value) {
			if (is_string($value) === true && $value !== '') {
				$strings[] = $value;
			}
		}

		return $strings;
	}//end nonEmptyStrings()

	/**
	 * The payload's `includeAncestors` flag as a boolean (absent = false).
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return bool Whether ancestor properties are requested.
	 */
	private static function includeAncestorsFrom(array $payload): bool {
		if (isset($payload['includeAncestors']) === true) {
			return filter_var($payload['includeAncestors'], FILTER_VALIDATE_BOOLEAN);
		}

		return false;
	}//end includeAncestorsFrom()

	/**
	 * The payload's numeric `targetRegister` as an int, or null.
	 *
	 * @param array<string, mixed> $payload The request body / parameters.
	 *
	 * @return int|null The target register id.
	 */
	private static function targetRegisterFrom(array $payload): ?int {
		if (isset($payload['targetRegister']) === true && is_numeric($payload['targetRegister']) === true) {
			return (int)$payload['targetRegister'];
		}

		return null;
	}//end targetRegisterFrom()

	/**
	 * Whether an explicit property subset was requested.
	 *
	 * @return bool True when a non-empty subset is set.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	public function hasSubset(): bool {
		return $this->propertySubset !== [];
	}//end hasSubset()
}//end class
