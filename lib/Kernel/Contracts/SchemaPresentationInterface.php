<?php
/**
 * SchemaPresentationInterface: the presentation settings of a Schema (icon, preview, lenses, list, geo, calendar, object source).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The presentation settings of a Schema (icon, preview, lenses, list, geo, calendar, object source); split out of SchemaInterface so
 * callers depend on 8 methods, not 59.
 */
interface SchemaPresentationInterface {

	/**
	 * Get the icon for the schema
	 *
	 * @return string|null The icon reference from Material Design Icons
	 */
	public function getIcon(): ?string;

	/**
	 * Set the icon for the schema
	 *
	 * @param string|null $icon The icon reference from Material Design Icons
	 *
	 * @return void
	 */
	public function setIcon(?string $icon): void;

	/**
	 * The schema's preview URL template, when it declares one.
	 *
	 * @return string|null The template, or null when the schema declares none.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public function getPreviewUrl(): ?string;

	/**
	 * Get the lens declarations from the schema configuration.
	 *
	 * A lens is a property that shows a referenced record's own field, live: it
	 * holds the path, never the value. Each entry is keyed by the property name
	 * it renders as and declares `through` (a reference property on this schema)
	 * and `property` (the property to read through it, dot paths allowed). An
	 * entry missing either key is dropped rather than half-applied.
	 *
	 * @return array<string, array{through: string, property: string, label?: string}>
	 *                                                                                The declared lenses, keyed by property name.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function getLenses(): array;

	/**
	 * Get the list-surface declaration from the schema configuration.
	 *
	 * A schema may say which columns a list shows and which fields it searches
	 * on, so the generic surface renders any object type without a list page of
	 * its own. A schema declaring neither keeps whatever the surface defaults
	 * to today.
	 *
	 * @return array The declared columns and search fields, each possibly empty.
	 *
	 * @psalm-return array{columns: array<int, array{property: string, label?: string}>, searchFields: array<int, string>}
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function getListPresentation(): array;

	/**
	 * Get the geographic-inheritance declaration from the schema configuration.
	 *
	 * A record may collect map features from the objects and parties it points
	 * at. Each entry names the reference property to follow; the collector
	 * stamps that name onto every feature it brings back, so a pin on a map can
	 * always say where it came from.
	 *
	 * @return array<int, array{through: string, label?: string}> The reference properties to collect from.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function getGeoInheritance(): array;

	/**
	 * Get the calendar provider configuration from the schema configuration
	 *
	 * Extracts the calendarProvider section from the configuration JSON.
	 * Returns null if not present or if enabled is false.
	 *
	 * @return array|null The calendar provider config array, or null if disabled/absent
	 */
	public function getCalendarProviderConfig(): ?array;

	/**
	 * Get the object-source declaration from the schema configuration.
	 *
	 * Reads the `x-openregister-object-source` annotation block (folded into the
	 * configuration column at save time). When present and valid, the schema's
	 * objects are served by the named ObjectSourceProvider instead of the magic
	 * table (see GetObject). Returns null when absent or when `provider` is not a
	 * non-empty string.
	 *
	 * A schema declaring `x-openregister-view: {view: <id or uuid>}` and no object
	 * source is served by the read-only `view` provider.
	 *
	 * @return array{provider: string, readOnly?: bool, config?: array}|null
	 *                                                                       The parsed object-source declaration, or null when absent/invalid.
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#task-2.2
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-req-qtype-001-a-saved-view-can-back-a-read-only-record-type
	 */
	public function getObjectSource(): ?array;
}
