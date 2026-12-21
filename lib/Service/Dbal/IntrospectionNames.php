<?php

/**
 * Names in an introspected database: short names, system objects, slugs.
 *
 * Split out of DatabaseIntrospectionService; stateless.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

/**
 * Answers name questions about tables and views of an introspected source.
 */
class IntrospectionNames {

	/**
	 * The engine namespaces whose objects are never user tables.
	 *
	 * @var array<int, string>
	 */
	private const SYSTEM_NAMESPACES = [
		'pg_catalog.',
		'information_schema.',
		'pg_toast.',
		'mysql.',
		'performance_schema.',
		'sys.',
	];

	/**
	 * Reduce a possibly-qualified identifier (`schema.table`) to its short name.
	 *
	 * @param string $name The identifier.
	 *
	 * @return string The unqualified name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function shortName(string $name): string {
		$pos = strrpos($name, '.');
		if ($pos === false) {
			return $name;
		}

		return substr($name, ($pos + 1));
	}//end shortName()

	/**
	 * Whether a table/view name belongs to a database system catalog.
	 *
	 * DBAL's schema manager can surface engine-internal objects — on
	 * PostgreSQL `listViews()` returns `pg_catalog.*` and
	 * `information_schema.*` views (observed live: `pg_user_mappings`
	 * appears in BOTH namespaces, colliding on one slug); MySQL exposes
	 * `mysql`/`performance_schema`/`sys`, SQLite reserves the `sqlite_`
	 * prefix. None of these are user data — a virtual register must never
	 * contain them.
	 *
	 * @param string $name The (possibly namespace-qualified) object name.
	 *
	 * @return bool True when the object is engine-internal.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function isSystemObject(string $name): bool {
		$lower = strtolower($name);
		$short = strtolower($this->shortName(name: $name));

		foreach (self::SYSTEM_NAMESPACES as $prefix) {
			if (str_starts_with($lower, $prefix) === true) {
				return true;
			}
		}

		// Unqualified engine-internal names: SQLite reserved tables and
		// PostgreSQL catalog objects surfaced without their namespace.
		return str_starts_with($short, 'sqlite_') === true
			|| str_starts_with($short, 'pg_') === true;
	}//end isSystemObject()

	/**
	 * Build a lowercase hyphenated slug from an arbitrary identifier.
	 *
	 * @param string $value The raw value.
	 *
	 * @return string The slug.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function slugify(string $value): string {
		$slug = strtolower($value);
		$slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
		return trim($slug, '-');
	}//end slugify()
}//end class
