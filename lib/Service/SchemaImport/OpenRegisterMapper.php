<?php

/**
 * OpenRegister Schema Import — OpenRegisterMapper.
 *
 * The guard rails every dialect's mapped properties pass before they become a
 * register schema: no type unions, formats only from the property validator's
 * allowlist, no presentation hints, `required` only from the source, and a
 * slug proposed with the provider's prefix. Each change is reported as a
 * warning with its path, so nothing is dropped silently.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyTables;

/**
 * Applies the mapping guard rails of design.md section 8 to mapped property definitions.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class OpenRegisterMapper {
	/**
	 * Keys that only describe how a form shows a value; they belong in a manifest, not on a schema.
	 *
	 * @var array<int, string>
	 */
	public const PRESENTATION_KEYS = ['widget', 'x-widget', 'x-display', 'placeholder', 'ui:widget', 'ui:options', 'ui:order'];

	/**
	 * Warning for a dropped null member or `nullable` flag.
	 *
	 * @var string
	 */
	public const NULLABLE_WARNING = 'nullable expressed by omitting the value';

	/**
	 * Warnings of the guard() call in progress, each with the property path.
	 *
	 * @var array<int, array{path: string, message: string}>
	 */
	private array $warnings = [];

	/**
	 * The names of the properties an importer marked required on the property itself.
	 *
	 * @param array<string, mixed> $properties The mapped properties.
	 *
	 * @return array<int, string> The names, in property order.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function requiredNames(array $properties): array {
		$marked = array_filter(
			$properties,
			static fn (mixed $definition): bool => is_array($definition) === true && ($definition['required'] ?? false) === true
		);
		return array_map('strval', array_keys($marked));
	}//end requiredNames()

	/**
	 * Guard a mapped property map and the source's required list.
	 *
	 * @param array<string, array<string, mixed>> $properties The mapped property definitions keyed by name.
	 * @param array<int, mixed>                   $required   The source's own required property names.
	 *
	 * @return GuardedSchema The guarded properties, the required names that exist, and the warnings.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function guard(array $properties, array $required = []): GuardedSchema {
		$this->warnings = [];
		$guarded        = [];
		foreach ($properties as $name => $definition) {
			$guarded[(string) $name] = $this->guardProperty(definition: $definition, path: (string) $name);
		}

		$kept = $this->existingRequired(required: $required, properties: $guarded);
		return new GuardedSchema(record: ['properties' => $guarded, 'required' => $kept, 'warnings' => $this->warnings]);
	}//end guard()

	/**
	 * The required names that are strings and exist as properties, once each, in source order.
	 *
	 * @param array<int, mixed>                   $required   The source's required names.
	 * @param array<string, array<string, mixed>> $properties The guarded properties.
	 *
	 * @return array<int, string> The kept names.
	 */
	private function existingRequired(array $required, array $properties): array {
		$kept = array_filter($required, static fn (mixed $name): bool => is_string($name) === true && isset($properties[$name]) === true);
		return array_values(array_unique($kept));
	}//end existingRequired()

	/**
	 * Guard one top-level property definition and its nested items and properties.
	 *
	 * The top level carries its required names in the schema's own list, so its flag is dropped.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The guarded definition.
	 */
	private function guardProperty(array $definition, string $path): array {
		$guarded = $this->guardDefinition(definition: $definition, path: $path);
		unset($guarded['required']);
		return $guarded;
	}//end guardProperty()

	/**
	 * Guard a property nested in another one; a `required: true` flag on it is kept, any other value is dropped.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The guarded definition.
	 */
	private function guardChild(array $definition, string $path): array {
		$flagged = (($definition['required'] ?? false) === true);
		$guarded = $this->guardDefinition(definition: $definition, path: $path);
		unset($guarded['required']);
		if ($flagged === true) {
			$guarded['required'] = true;
		}

		return $guarded;
	}//end guardChild()

	/**
	 * Guard one property definition and, recursively, its items and nested properties.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The guarded definition, `required` untouched.
	 */
	private function guardDefinition(array $definition, string $path): array {
		$definition = $this->singleType(definition: $definition, path: $path);
		$definition = $this->allowedFormat(definition: $definition, path: $path);
		$definition = $this->withoutPresentation(definition: $definition, path: $path);

		if (isset($definition['items']) === true && is_array($definition['items']) === true) {
			$definition['items'] = $this->guardChild(definition: $definition['items'], path: $path . '.items');
		}

		if (isset($definition['properties']) === true && is_array($definition['properties']) === true) {
			$definition['properties'] = $this->guardNested(properties: $definition['properties'], path: $path);
		}

		return $definition;
	}//end guardDefinition()

	/**
	 * Guard the nested properties of an object property; anything that is not a definition stays as it is.
	 *
	 * @param array<string, mixed> $properties The nested properties.
	 * @param string               $path       The parent's path.
	 *
	 * @return array<string, mixed> The guarded nested properties.
	 */
	private function guardNested(array $properties, string $path): array {
		foreach ($properties as $name => $nested) {
			if (is_array($nested) === true) {
				$properties[$name] = $this->guardChild(definition: $nested, path: $path . '.' . $name);
			}
		}

		return $properties;
	}//end guardNested()

	/**
	 * Replace a type union by its first non-null member and drop `nullable`.
	 *
	 * A union on one property makes OpenRegister drop the whole schema, so it never survives.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The definition with a single type.
	 */
	private function singleType(array $definition, string $path): array {
		$union    = (isset($definition['type']) === true && is_array($definition['type']) === true);
		$nullable = array_key_exists('nullable', $definition);
		if ($union === false && $nullable === false) {
			return $definition;
		}

		if ($union === true) {
			$definition['type'] = $this->firstNonNull(types: $definition['type']);
		}

		unset($definition['nullable']);
		$this->warn(path: $path, message: self::NULLABLE_WARNING);
		return $definition;
	}//end singleType()

	/**
	 * The first non-null string member of a type union, or `string` when there is none.
	 *
	 * @param array<int|string, mixed> $types The union members.
	 *
	 * @return string The single type.
	 */
	private function firstNonNull(array $types): string {
		foreach ($types as $type) {
			if (is_string($type) === true && $type !== 'null') {
				return $type;
			}
		}

		return 'string';
	}//end firstNonNull()

	/**
	 * Move a format the property validator does not know to `x-source-format`.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The definition with an allowed format or none.
	 */
	private function allowedFormat(array $definition, string $path): array {
		if (isset($definition['format']) === false) {
			return $definition;
		}

		$format = $definition['format'];
		if (is_string($format) === true && in_array($format, PropertyVocabularyTables::stringFormats(), true) === true) {
			return $definition;
		}

		unset($definition['format']);
		if (is_scalar($format) === true) {
			$definition['x-source-format'] = (string) $format;
		}

		$this->warn(path: $path, message: sprintf('format %s is not supported and is kept as x-source-format', json_encode($format)));
		return $definition;
	}//end allowedFormat()

	/**
	 * Drop presentation hints; a form's look belongs in a manifest.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $path       Its path, for warnings.
	 *
	 * @return array<string, mixed> The definition without presentation keys.
	 */
	private function withoutPresentation(array $definition, string $path): array {
		foreach (array_intersect(self::PRESENTATION_KEYS, array_keys($definition)) as $key) {
			unset($definition[$key]);
			$this->warn(path: $path, message: sprintf('presentation hint "%s" dropped', $key));
		}

		return $definition;
	}//end withoutPresentation()

	/**
	 * Record a warning for the guard() call in progress.
	 *
	 * @param string $path    The property path.
	 * @param string $message What changed.
	 *
	 * @return void
	 */
	private function warn(string $path, string $message): void {
		$this->warnings[] = ['path' => $path, 'message' => $message];
	}//end warn()

	/**
	 * Propose a slug: the provider's prefix plus the kebab-case title.
	 *
	 * @param SchemaProvider $provider The provider; presets carry a prefix, custom providers default to none.
	 * @param string         $title    The schema title from the source.
	 *
	 * @return string The proposed slug.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function proposeSlug(SchemaProvider $provider, string $title): string {
		$base = $this->kebab(text: $title);
		if ($base === '') {
			$base = 'schema';
		}

		$prefix = $this->kebab(text: $provider->slugPrefix);
		if ($prefix === '') {
			return $base;
		}

		return $prefix . '-' . $base;
	}//end proposeSlug()

	/**
	 * The slug the user chose, as a slug, or null when they chose none.
	 *
	 * @param string|null $chosen The slug from the wizard's target step.
	 *
	 * @return string|null The kebab-case slug, or null to use the proposed one.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function chosenSlug(?string $chosen): ?string {
		$slug = $this->kebab(text: (string) $chosen);
		if ($slug === '') {
			return null;
		}

		return $slug;
	}//end chosenSlug()

	/**
	 * Whether a slug is already taken in the target register.
	 *
	 * @param string             $slug     The proposed slug.
	 * @param array<int, string> $existing The slugs of the target register's schemas.
	 *
	 * @return bool True when the import must stop until the slug changes or the existing schema is updated.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function collides(string $slug, array $existing): bool {
		return in_array(strtolower($slug), array_map('strtolower', $existing), true);
	}//end collides()

	/**
	 * Lowercase ASCII words joined by dashes; CamelCase is split.
	 *
	 * @param string $text The text.
	 *
	 * @return string The kebab-case slug, possibly empty.
	 */
	private function kebab(string $text): string {
		$text  = (string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $text);
		$ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
		if ($ascii === false) {
			$ascii = $text;
		}

		return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
	}//end kebab()
}//end class
