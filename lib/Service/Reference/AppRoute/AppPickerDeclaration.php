<?php

/**
 * The Smart Picker entry an app asks for in its manifest's `references.picker`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

/**
 * The register and schema pairs an app's own Smart Picker entry searches.
 *
 * `references.picker` is `true` (search every schema the app declares a deep
 * link for) or an object with an optional `schemas` list of schema slugs.
 * Only schemas with a `deepLinks` entry are searched, because a search hit
 * links to the app through its deep link; a schema routed only by a `detail`
 * page would link to OpenRegister's own page instead. A block of any other shape is ignored with one debug line:
 * the app then gets no picker entry, and its routes still compile.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerDeclaration {

	/**
	 * Constructor.
	 *
	 * @param list<array{register: string, schema: string}> $targets The register and schema slug pairs to search, in manifest order.
	 */
	public function __construct(
		public readonly array $targets,
	) {
	}//end __construct()

	/**
	 * The picker entry the manifest asks for, or null when it asks for none or the block is invalid.
	 *
	 * @param array<string, mixed> $manifest The decoded src/manifest.json.
	 * @param array<int, AppRoute> $routes   The app's compiled routes.
	 *
	 * @return self|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-apps-adopt-by-declaration
	 */
	public static function fromManifest(array $manifest, array $routes): ?self {
		$schemas = self::schemasOf(picker: self::pickerOf(manifest: $manifest));
		if ($schemas === false) {
			return null;
		}

		$targets = self::targetsOf(routes: $routes, schemas: $schemas);
		if ($targets === []) {
			return null;
		}

		return new self(targets: $targets);
	}//end fromManifest()

	/**
	 * Whether the manifest asks for a picker entry in a shape that is not allowed.
	 *
	 * An absent block and `false` ask for none and are not invalid.
	 *
	 * @param array<string, mixed> $manifest The decoded src/manifest.json.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-apps-adopt-by-declaration
	 */
	public static function invalidIn(array $manifest): bool {
		$picker = self::pickerOf(manifest: $manifest);
		if ($picker === null || $picker === false) {
			return false;
		}

		return self::schemasOf(picker: $picker) === false;
	}//end invalidIn()

	/**
	 * The schema slugs of the targets.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function schemaSlugs(): array {
		return array_values(array_unique(array_column($this->targets, 'schema')));
	}//end schemaSlugs()

	/**
	 * The declaration as a cacheable array.
	 *
	 * @return array{targets: list<array{register: string, schema: string}>}
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function toArray(): array {
		return ['targets' => $this->targets];
	}//end toArray()

	/**
	 * A declaration from its cached array.
	 *
	 * @param array<string, mixed> $data The array toArray() produced.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function fromArray(array $data): self {
		$targets = [];
		foreach ((array)($data['targets'] ?? []) as $target) {
			$targets[] = ['register' => (string)$target['register'], 'schema' => (string)$target['schema']];
		}

		return new self(targets: $targets);
	}//end fromArray()

	/**
	 * The raw picker value, null when absent, false for an explicit false or a references block that is not an object.
	 *
	 * @param array<string, mixed> $manifest The decoded manifest.
	 *
	 * @return mixed
	 */
	private static function pickerOf(array $manifest): mixed {
		$references = $manifest['references'] ?? null;
		if (is_array($references) === false) {
			return null;
		}

		return $references['picker'] ?? null;
	}//end pickerOf()

	/**
	 * The declared schema slugs: null for every deep-linked schema, false for no entry or an invalid block.
	 *
	 * @param mixed $picker The `references.picker` value.
	 *
	 * @return list<string>|null|false
	 */
	private static function schemasOf(mixed $picker): array|null|false {
		if ($picker === true) {
			return null;
		}

		if (self::isPickerObject(picker: $picker) === false) {
			return false;
		}

		if (array_key_exists('schemas', $picker) === false) {
			return null;
		}

		return self::slugList(value: $picker['schemas']);
	}//end schemasOf()

	/**
	 * Whether the value is a JSON object (an empty one included), not a list.
	 *
	 * @param mixed $picker The `references.picker` value.
	 *
	 * @return bool
	 */
	private static function isPickerObject(mixed $picker): bool {
		return is_array($picker) === true && ($picker === [] || array_is_list($picker) === false);
	}//end isPickerObject()

	/**
	 * A non-empty list of non-empty strings, or false.
	 *
	 * @param mixed $value The `schemas` value.
	 *
	 * @return list<string>|false
	 */
	private static function slugList(mixed $value): array|false {
		if (self::isNonEmptyList(value: $value) === false || self::allSlugs(values: $value) === false) {
			return false;
		}

		return $value;
	}//end slugList()

	/**
	 * Whether the value is a non-empty list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyList(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === true;
	}//end isNonEmptyList()

	/**
	 * Whether every value is a non-empty string.
	 *
	 * @param array<int, mixed> $values The values.
	 *
	 * @return bool
	 */
	private static function allSlugs(array $values): bool {
		foreach ($values as $slug) {
			if (is_string($slug) === false || $slug === '') {
				return false;
			}
		}

		return true;
	}//end allSlugs()

	/**
	 * The register and schema pairs of the deep-link routes, narrowed to the declared schemas.
	 *
	 * @param array<int, AppRoute> $routes  The compiled routes.
	 * @param list<string>|null    $schemas The declared schema slugs, or null for all.
	 *
	 * @return list<array{register: string, schema: string}>
	 */
	private static function targetsOf(array $routes, ?array $schemas): array {
		$targets = [];
		foreach ($routes as $route) {
			if (self::isSearchable(route: $route) === true && self::isDeclared(route: $route, schemas: $schemas) === true) {
				$target = ['register' => (string)$route->registerSlug, 'schema' => (string)$route->schemaSlug];
				$targets[$target['register'].'/'.$target['schema']] = $target;
			}
		}

		return array_values($targets);
	}//end targetsOf()

	/**
	 * Whether the route is a deep link with a literal register and schema, so its hits link to the app.
	 *
	 * @param AppRoute $route The route.
	 *
	 * @return bool
	 */
	private static function isSearchable(AppRoute $route): bool {
		return $route->source === AppRoute::SOURCE_DEEP_LINK && $route->registerSlug !== null && $route->schemaSlug !== null;
	}//end isSearchable()

	/**
	 * Whether the route's schema is one the app declared, or the app declared none (every schema).
	 *
	 * @param AppRoute          $route   The route.
	 * @param list<string>|null $schemas The declared schema slugs, or null for all.
	 *
	 * @return bool
	 */
	private static function isDeclared(AppRoute $route, ?array $schemas): bool {
		return $schemas === null || in_array($route->schemaSlug, $schemas, true) === true;
	}//end isDeclared()
}//end class
