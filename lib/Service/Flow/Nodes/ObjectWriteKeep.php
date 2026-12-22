<?php

/**
 * Fields an object-write step keeps from the stored object on update.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * Applies an object-write `keep` rule: what another process owns once the object exists.
 *
 * The rule is `{fields: [], propertiesByName: {path, names: []}, tagPrefixes: []}`.
 * On a create nothing changes. On an update:
 * - a kept top-level field takes the stored value, and stays absent when the stored object has none;
 * - stored entries of the list at `propertiesByName.path` whose `name` is kept replace the mapped ones;
 * - stored tags (at `tags`) that start with a kept prefix replace the mapped tags with that prefix.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-keeps-fields-the-target-owns-on-update-req-fesr-010
 */
final class ObjectWriteKeep {
	/**
	 * The default list that `propertiesByName` reads, when the rule names no path.
	 */
	public const DEFAULT_PROPERTIES_PATH = 'properties';

	/**
	 * The field holding the tags `tagPrefixes` applies to.
	 */
	public const TAGS_FIELD = 'tags';

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>    $rule   The `keep` configuration.
	 * @param ObjectWriteSchemaFields $schema The target schema's fields; `unmapped` never re-sends a readOnly one.
	 */
	public function __construct(
		private readonly array $rule = [],
		private readonly ObjectWriteSchemaFields $schema = new ObjectWriteSchemaFields(),
	) {
	}//end __construct()

	/**
	 * The same rule for a target schema, so `unmapped` can leave that schema's readOnly fields out.
	 *
	 * @param ObjectWriteSchemaFields $schema The target schema's fields.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-keep-freezes-a-named-field-readonly-or-not-req-fesr-015
	 */
	public function forSchema(ObjectWriteSchemaFields $schema): self {
		return new self(rule: $this->rule, schema: $schema);
	}//end forSchema()

	/**
	 * Whether the rule keeps anything at all.
	 *
	 * @return bool True when at least one part is configured.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-keeps-fields-the-target-owns-on-update-req-fesr-010
	 */
	public function isEmpty(): bool {
		return $this->fields() === [] && $this->propertyNames() === [] && $this->tagPrefixes() === [] && $this->keepsUnmapped() === false;
	}//end isEmpty()

	/**
	 * The fields to write, with the kept parts taken from the stored object.
	 *
	 * @param array<string, mixed>|null $stored The stored object, null on a create.
	 * @param array<string, mixed> $fields The mapped fields.
	 *
	 * @return array<string, mixed> The fields to write.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-keeps-fields-the-target-owns-on-update-req-fesr-010
	 */
	public function apply(?array $stored, array $fields): array {
		if ($stored === null || $this->isEmpty() === true) {
			return $fields;
		}

		$fields = $this->keepTags(stored: $stored, fields: $fields);
		$fields = $this->keepProperties(stored: $stored, fields: $fields);
		$fields = $this->keepUnmapped(stored: $stored, fields: $fields);

		return $this->keepFields(stored: $stored, fields: $fields);
	}//end apply()

	/**
	 * Whether the rule keeps every field the mapping does not write.
	 *
	 * @return bool
	 */
	private function keepsUnmapped(): bool {
		return ($this->rule['unmapped'] ?? false) === true;
	}//end keepsUnmapped()

	/**
	 * Under `unmapped: true`, every stored field the mapping does not write is written back as stored.
	 *
	 * Only fields the schema declares and does not mark readOnly; never the identity keys.
	 * A `replace: true` write then clears only the fields the mapping owns.
	 *
	 * @param array<string, mixed> $stored The stored object.
	 * @param array<string, mixed> $fields The mapped fields.
	 *
	 * @return array<string, mixed> The fields to write.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-keep-can-hold-every-field-the-mapping-does-not-own-req-fesr-018
	 */
	private function keepUnmapped(array $stored, array $fields): array {
		if ($this->keepsUnmapped() === false) {
			return $fields;
		}

		foreach (array_diff_key($stored, $fields) as $name => $value) {
			if ($this->ownedByTheStore(name: (string)$name) === false) {
				$fields[$name] = $value;
			}
		}

		return $fields;
	}//end keepUnmapped()

	/**
	 * Whether a stored field is the store's own: an identity key, undeclared, or readOnly.
	 *
	 * @param string $name The field name.
	 *
	 * @return bool
	 */
	private function ownedByTheStore(string $name): bool {
		return in_array($name, ['uuid', 'id', '@self'], true) === true
			|| $this->schema->declares(name: $name) === false
			|| $this->schema->isReadOnly(name: $name) === true;
	}//end ownedByTheStore()

	/**
	 * The kept top-level field names.
	 *
	 * @return list<string>
	 */
	private function fields(): array {
		return $this->strings(value: ($this->rule['fields'] ?? []));
	}//end fields()

	/**
	 * The kept property names.
	 *
	 * @return list<string>
	 */
	private function propertyNames(): array {
		$byName = ($this->rule['propertiesByName'] ?? []);
		if (is_array($byName) === false) {
			return [];
		}

		return $this->strings(value: ($byName['names'] ?? []));
	}//end propertyNames()

	/**
	 * The list `propertiesByName` reads.
	 *
	 * @return string
	 */
	private function propertiesPath(): string {
		$byName = ($this->rule['propertiesByName'] ?? []);
		$path = '';
		if (is_array($byName) === true) {
			$path = trim((string)($byName['path'] ?? ''));
		}

		if ($path === '') {
			return self::DEFAULT_PROPERTIES_PATH;
		}

		return $path;
	}//end propertiesPath()

	/**
	 * The kept tag prefixes.
	 *
	 * @return list<string>
	 */
	private function tagPrefixes(): array {
		return $this->strings(value: ($this->rule['tagPrefixes'] ?? []));
	}//end tagPrefixes()

	/**
	 * The non-empty strings of a configured list.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return list<string>
	 */
	private function strings(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$out = [];
		foreach ($value as $entry) {
			if (is_string($entry) === true && trim($entry) !== '') {
				$out[] = trim($entry);
			}
		}

		return $out;
	}//end strings()

	/**
	 * Top-level fields the target owns: the stored value stands, readOnly or not, and an absent one stays absent.
	 *
	 * @param array<string, mixed> $stored The stored object.
	 * @param array<string, mixed> $fields The mapped fields.
	 *
	 * @return array<string, mixed>
	 */
	private function keepFields(array $stored, array $fields): array {
		foreach ($this->fields() as $name) {
			unset($fields[$name]);
			// A field named here is frozen at its stored value, readOnly ones included: left out of a replace
			// write, a generated identifier would read as cleared and be refused.
			if (array_key_exists($name, $stored) === true) {
				$fields[$name] = $stored[$name];
			}
		}

		return $fields;
	}//end keepFields()

	/**
	 * Mapped tags without the kept prefixes, then the stored tags with them.
	 *
	 * @param array<string, mixed> $stored The stored object.
	 * @param array<string, mixed> $fields The mapped fields.
	 *
	 * @return array<string, mixed>
	 */
	private function keepTags(array $stored, array $fields): array {
		if ($this->tagPrefixes() === [] || isset($fields[self::TAGS_FIELD]) === false) {
			return $fields;
		}

		$mapped = array_filter(
			(array)$fields[self::TAGS_FIELD],
			fn (mixed $tag): bool => is_string($tag) === true && $this->keptTag(tag: $tag) === false
		);
		$kept = array_filter(
			(array)($stored[self::TAGS_FIELD] ?? []),
			fn (mixed $tag): bool => is_string($tag) === true && $this->keptTag(tag: $tag) === true
		);

		$fields[self::TAGS_FIELD] = array_values(array_unique([...$mapped, ...$kept]));

		return $fields;
	}//end keepTags()

	/**
	 * Whether a tag starts with a kept prefix.
	 *
	 * @param string $tag The tag.
	 *
	 * @return bool
	 */
	private function keptTag(string $tag): bool {
		foreach ($this->tagPrefixes() as $prefix) {
			if (str_starts_with($tag, $prefix) === true) {
				return true;
			}
		}

		return false;
	}//end keptTag()

	/**
	 * Mapped property entries, each kept name replaced by its stored entry (or dropped when none is stored).
	 *
	 * @param array<string, mixed> $stored The stored object.
	 * @param array<string, mixed> $fields The mapped fields.
	 *
	 * @return array<string, mixed>
	 */
	private function keepProperties(array $stored, array $fields): array {
		$path = $this->propertiesPath();
		if ($this->propertyNames() === [] || isset($fields[$path]) === false) {
			return $fields;
		}

		$mapped = array_filter((array)$fields[$path], fn (mixed $entry): bool => $this->keptEntry(entry: $entry) === false);
		$kept = array_filter((array)($stored[$path] ?? []), fn (mixed $entry): bool => $this->keptEntry(entry: $entry) === true);
		$fields[$path] = [...array_values($mapped), ...array_values($kept)];

		return $fields;
	}//end keepProperties()

	/**
	 * Whether a list entry is a property entry whose name is kept.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool
	 */
	private function keptEntry(mixed $entry): bool {
		return is_array($entry) === true && in_array(($entry['name'] ?? null), $this->propertyNames(), true) === true;
	}//end keptEntry()
}//end class
