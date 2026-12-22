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
		$warnings = [];
		$guarded  = [];
		foreach ($properties as $name => $definition) {
			$guarded[(string) $name] = $this->guardProperty(definition: $definition, path: (string) $name, warnings: $warnings);
		}

		$kept = [];
		foreach ($required as $name) {
			if (is_string($name) === true && isset($guarded[$name]) === true && in_array($name, $kept, true) === false) {
				$kept[] = $name;
			}
		}

		return new GuardedSchema(properties: $guarded, required: $kept, warnings: $warnings);
	}//end guard()

	/**
	 * Guard one property definition and its nested items and properties.
	 *
	 * @param array<string, mixed>                          $definition The property definition.
	 * @param string                                        $path       Its path, for warnings.
	 * @param array<int, array{path: string, message: string}> $warnings   Collected warnings, appended to.
	 *
	 * @return array<string, mixed> The guarded definition.
	 */
	private function guardProperty(array $definition, string $path, array &$warnings): array {
		$definition = $this->singleType(definition: $definition, path: $path, warnings: $warnings);
		$definition = $this->allowedFormat(definition: $definition, path: $path, warnings: $warnings);
		$definition = $this->withoutPresentation(definition: $definition, path: $path, warnings: $warnings);
		unset($definition['required']);

		if (isset($definition['items']) === true && is_array($definition['items']) === true) {
			$definition['items'] = $this->guardProperty(definition: $definition['items'], path: $path . '.items', warnings: $warnings);
		}

		if (isset($definition['properties']) === true && is_array($definition['properties']) === true) {
			foreach ($definition['properties'] as $name => $nested) {
				if (is_array($nested) === true) {
					$definition['properties'][$name] = $this->guardProperty(definition: $nested, path: $path . '.' . $name, warnings: $warnings);
				}
			}
		}

		return $definition;
	}//end guardProperty()

	/**
	 * Replace a type union by its first non-null member and drop `nullable`.
	 *
	 * A union on one property makes OpenRegister drop the whole schema, so it never survives.
	 *
	 * @param array<string, mixed>                          $definition The property definition.
	 * @param string                                        $path       Its path, for warnings.
	 * @param array<int, array{path: string, message: string}> $warnings   Collected warnings, appended to.
	 *
	 * @return array<string, mixed> The definition with a single type.
	 */
	private function singleType(array $definition, string $path, array &$warnings): array {
		$dropped = false;
		if (isset($definition['type']) === true && is_array($definition['type']) === true) {
			$members = array_values(array_filter($definition['type'], static fn (mixed $type): bool => is_string($type) === true && $type !== 'null'));
			$definition['type'] = ($members[0] ?? 'string');
			$dropped = true;
		}

		if (array_key_exists('nullable', $definition) === true) {
			unset($definition['nullable']);
			$dropped = true;
		}

		if ($dropped === true) {
			$warnings[] = ['path' => $path, 'message' => self::NULLABLE_WARNING];
		}

		return $definition;
	}//end singleType()

	/**
	 * Move a format the property validator does not know to `x-source-format`.
	 *
	 * @param array<string, mixed>                          $definition The property definition.
	 * @param string                                        $path       Its path, for warnings.
	 * @param array<int, array{path: string, message: string}> $warnings   Collected warnings, appended to.
	 *
	 * @return array<string, mixed> The definition with an allowed format or none.
	 */
	private function allowedFormat(array $definition, string $path, array &$warnings): array {
		if (isset($definition['format']) === false) {
			return $definition;
		}

		$format = $definition['format'];
		if (is_string($format) === true && in_array($format, PropertyValidatorHandler::STRING_FORMATS, true) === true) {
			return $definition;
		}

		unset($definition['format']);
		if (is_scalar($format) === true) {
			$definition['x-source-format'] = (string) $format;
		}

		$warnings[] = ['path' => $path, 'message' => sprintf('format "%s" is not supported and is kept as x-source-format', json_encode($format))];
		return $definition;
	}//end allowedFormat()

	/**
	 * Drop presentation hints; a form's look belongs in a manifest.
	 *
	 * @param array<string, mixed>                          $definition The property definition.
	 * @param string                                        $path       Its path, for warnings.
	 * @param array<int, array{path: string, message: string}> $warnings   Collected warnings, appended to.
	 *
	 * @return array<string, mixed> The definition without presentation keys.
	 */
	private function withoutPresentation(array $definition, string $path, array &$warnings): array {
		foreach (self::PRESENTATION_KEYS as $key) {
			if (array_key_exists($key, $definition) === true) {
				unset($definition[$key]);
				$warnings[] = ['path' => $path, 'message' => sprintf('presentation hint "%s" dropped', $key)];
			}
		}

		return $definition;
	}//end withoutPresentation()

	/**
	 * Propose a slug: the override when given, else the provider's prefix plus the kebab-case title.
	 *
	 * @param SchemaProvider $provider The provider; its `slugPrefix` is proposed for presets.
	 * @param string         $title    The schema title from the source.
	 * @param string|null    $override The slug the user chose, or null.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function proposeSlug(SchemaProvider $provider, string $title, ?string $override = null): string {
		if ($override !== null && $this->kebab(text: $override) !== '') {
			return $this->kebab(text: $override);
		}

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
