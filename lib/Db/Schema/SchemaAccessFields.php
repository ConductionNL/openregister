<?php

/**
 * A schema's access and write-regime columns: authorization, sharing, immutability, search and Smart Picker.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * A schema's access and write-regime columns: authorization, sharing, immutability, search and Smart Picker.
 *
 * The properties stay Schema columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait SchemaAccessFields {
	/**
	 * JSON object describing authorizations
	 *
	 * @var array|null JSON object describing authorizations
	 */
	protected ?array $authorization = [];

	/**
	 * The organisations that may READ this schema as shared master data.
	 *
	 * The `organisation` column is the HOLDER; this list is who else may read
	 * it. A case type and a party are the two the corpus asks for at this
	 * grain: every entity in the samenwerkingsverband reads one definition of
	 * "vergunningaanvraag" rather than keeping a copy that drifts.
	 *
	 * NULL or an empty list means nothing is shared, which is what every row
	 * written before this column existed says.
	 *
	 * @var array|null List of consumer organisation UUIDs
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	protected ?array $sharedWith = null;

	/**
	 * Whether this schema is immutable (cannot be changed after creation)
	 *
	 * @var boolean
	 */
	protected bool $immutable = false;

	/**
	 * Whether objects of this schema are append-only (INSERT allowed; UPDATE and DELETE rejected)
	 *
	 * When true, new objects can be created but existing objects cannot be mutated or removed.
	 * This is used for append-only audit logs (e.g. xAPI statements, compliance attestations)
	 * where immutability of past records is a business or legal requirement.
	 *
	 * @var boolean
	 */
	protected bool $appendOnly = false;

	/**
	 * Whether objects of this schema are included in search
	 *
	 * When set to false, objects of this schema are excluded from search,
	 * making them unsearchable through the search functionality but still accessible
	 * through direct API calls.
	 *
	 * @var boolean Whether this schema should be searchable (default: true)
	 */
	protected bool $searchable = true;

	/**
	 * Whether this schema opts in to its own Smart Picker entry
	 *
	 * Gates functionality only for a schema-scoped Smart Picker provider
	 * (`AbstractSchemaReferenceProvider`/`AbstractSchemaSearchProvider`
	 * subclass registered by a consuming app): when `false`, that provider's
	 * `matchReference()`/`resolveReference()`/`search()` are all functionally
	 * inert for this schema. It does NOT remove the provider's entry from
	 * the Smart Picker's "Select provider" list — that list is populated
	 * once at app boot from static class registration, which never consults
	 * this runtime flag. Default `false`: opt-in, unlike `searchable`'s
	 * opt-out default, because exposing a schema as its own picker entry is
	 * a more visible, deliberate choice than being included in generic
	 * search.
	 *
	 * @var boolean Whether this schema opts in to its own Smart Picker entry (default: false)
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	protected bool $smartPickerEnabled = false;
}//end trait
