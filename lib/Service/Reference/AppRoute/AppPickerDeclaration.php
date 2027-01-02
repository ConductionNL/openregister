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

use Psr\Log\LoggerInterface;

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
	 * @param array<string, mixed>  $manifest The decoded src/manifest.json.
	 * @param array<int, AppRoute>  $routes   The app's compiled routes.
	 * @param LoggerInterface|null  $logger   Receives one debug line for an invalid block.
	 *
	 * @return self|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-apps-adopt-by-declaration
	 */
	public static function fromManifest(array $manifest, array $routes, ?LoggerInterface $logger=null): ?self {
		$picker = self::pickerOf(manifest: $manifest);
		if ($picker === null || $picker === false) {
			return null;
		}

		$schemas = self::schemasOf(picker: $picker);
		if ($schemas === false) {
			$logger?->debug('[AppPickerDeclaration] Ignored an invalid references.picker block.');
			return null;
		}

		$targets = self::targetsOf(routes: $routes, schemas: $schemas);
		if ($targets === []) {
			return null;
		}

		return new self(targets: $targets);
	}//end fromManifest()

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
	 * The declared schema slugs: null for every routed schema, false for an invalid block.
	 *
	 * @param mixed $picker The `references.picker` value.
	 *
	 * @return list<string>|null|false
	 */
	private static function schemasOf(mixed $picker): array|null|false {
		if ($picker === true) {
			return null;
		}

		if (is_array($picker) === false || ($picker !== [] && array_is_list($picker) === true)) {
			return false;
		}

		if (array_key_exists('schemas', $picker) === false) {
			return null;
		}

		return self::slugList(value: $picker['schemas']);
	}//end schemasOf()

	/**
	 * A non-empty list of non-empty strings, or false.
	 *
	 * @param mixed $value The `schemas` value.
	 *
	 * @return list<string>|false
	 */
	private static function slugList(mixed $value): array|false {
		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			return false;
		}

		foreach ($value as $slug) {
			if (is_string($slug) === false || $slug === '') {
				return false;
			}
		}

		return $value;
	}//end slugList()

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
			if ($route->source !== AppRoute::SOURCE_DEEP_LINK || $route->registerSlug === null || $route->schemaSlug === null) {
				continue;
			}

			if ($schemas !== null && in_array($route->schemaSlug, $schemas, true) === false) {
				continue;
			}

			$targets[$route->registerSlug.'/'.$route->schemaSlug] = ['register' => $route->registerSlug, 'schema' => $route->schemaSlug];
		}

		return array_values($targets);
	}//end targetsOf()
}//end class
