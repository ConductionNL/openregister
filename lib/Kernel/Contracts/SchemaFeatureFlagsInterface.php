<?php
/**
 * SchemaFeatureFlagsInterface: the feature switches of a Schema (search, federation, smart picker, chat indexing, not-supplied reasons).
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
 * The feature switches of a Schema (search, federation, smart picker, chat indexing, not-supplied reasons); split out of SchemaInterface so
 * callers depend on 7 methods of its own; the retention switches come from SchemaRetentionFlagsInterface.
 */
interface SchemaFeatureFlagsInterface extends SchemaRetentionFlagsInterface {

	/**
	 * Check whether this schema should be searchable in SOLR
	 *
	 * @return bool True if schema objects should be indexed in SOLR
	 */
	public function isSearchable(): bool;

	/**
	 * Whether this schema's objects may be shared with a principal at another instance.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	public function isFederatable(): bool;

	/**
	 * Set whether this schema should be searchable in SOLR
	 *
	 * @param bool $searchable Whether schema objects should be indexed in SOLR
	 *
	 * @return void
	 */
	public function setSearchable(bool $searchable): void;

	/**
	 * Check whether this schema opts in to its own Smart Picker entry
	 *
	 * Named `is...()` rather than `get...()` (unlike this column's own
	 * `@spec` prose in the schema-scoped-smart-picker change, which used
	 * `getSmartPickerEnabled()`) to match this class's REAL existing
	 * boolean-getter convention (`isSearchable()`, not `getSearchable()`)
	 * and PHPMD's `BooleanGetMethodName` rule, which a real declared
	 * `get...()` boolean getter — unlike a magic `@method` one — triggers.
	 *
	 * @return bool True if a schema-scoped Smart Picker provider for this
	 *              schema should be functionally active
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	public function isSmartPickerEnabled(): bool;

	/**
	 * Set whether this schema opts in to its own Smart Picker entry
	 *
	 * @param bool $smartPickerEnabled Whether a schema-scoped Smart Picker
	 *                                 provider for this schema should be
	 *                                 functionally active
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	public function setSmartPickerEnabled(bool $smartPickerEnabled): void;

	/**
	 * The reasons this schema accepts for a value that was not supplied.
	 *
	 * Returns a map of code to label, empty when the schema administers none.
	 * The single definition of "which reasons may this schema use": no caller
	 * re-reads the annotation, for the same reason nothing re-reads the
	 * archiving one.
	 *
	 * @return array<string, string> Reason codes mapped to their labels.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function notSuppliedReasons(): array;

	/**
	 * Check whether this schema's objects are opted into Context Chat indexing.
	 *
	 * Reads the `x-openregister-contextchat` annotation (default OFF). Follows
	 * the same `x-openregister-*` boolean-flag convention as other schema
	 * annotations — objects of this schema are only ever submitted to
	 * `OCP\ContextChat` when this returns true AND the object independently
	 * satisfies the publication predicate (see ContextChatSubmissionListener).
	 *
	 * @return bool True when the schema opted in to Context Chat indexing.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function isContextChatIndexingEnabled(): bool;
}
