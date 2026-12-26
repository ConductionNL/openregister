<?php
/**
 * SchemaRetentionFlagsInterface: the append-only, archival, archiving and preservation switches of a Schema.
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
 * The retention switches of a Schema (append-only, archival annotation, archiving, preservation); split out of
 * SchemaFeatureFlagsInterface so callers that gate deletes depend on 4 methods.
 */
interface SchemaRetentionFlagsInterface {

	/**
	 * Check whether objects of this schema are append-only.
	 *
	 * When true, INSERT is permitted but UPDATE and DELETE are rejected with
	 * HTTP 405 and error code SCHEMA_APPEND_ONLY.
	 *
	 * @return bool True if the schema is append-only
	 */
	public function isAppendOnly(): bool;

	/**
	 * Check whether this schema declares `x-openregister-archival`.
	 *
	 * An archival schema holds legally retained records: user-driven deletes are
	 * rejected with HTTP 403 and error code SCHEMA_ARCHIVAL_IMMUTABLE, and rows
	 * leave only through {@see \OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask}
	 * when they pass their retention, or through the administrative
	 * `openregister:objects:purge --force` CLI path.
	 *
	 * This is the single definition of "is archival". Every gate MUST ask here
	 * rather than re-reading the annotation, so a second delete route cannot
	 * quietly disagree with the first.
	 *
	 * @return bool True if the schema declares the archival annotation.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function hasArchivalAnnotation(): bool;

	/**
	 * Whether this schema offers archiving.
	 *
	 * ⚠️ NOT the same question as {@see self::hasArchivalAnnotation()}, and the
	 * two annotations are not spellings of each other.
	 * `x-openregister-archival` declares a legally retained schema whose rows a
	 * user may not delete at all. `x-openregister-archive` declares that this
	 * schema's objects have a finished state and may be taken out of the
	 * working views by hand. A schema can carry either, both, or neither.
	 *
	 * The rule is declared once on the schema rather than decided by each app
	 * that renders a button (ADR-031), so a schema with no finished state never
	 * grows an action nobody uses.
	 *
	 * @return bool True when the schema declares `x-openregister-archive` with
	 *              `enabled: true`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function isArchivingEnabled(): bool;

	/**
	 * Whether this schema offers the preservation (statisch) regime.
	 *
	 * Independent of {@see self::isArchivingEnabled()}: a schema may offer the
	 * archive state, the preservation state, both or neither.
	 *
	 * @return bool True when the schema declares `x-openregister-preserve` with `enabled: true`.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	public function isPreservationEnabled(): bool;
}
