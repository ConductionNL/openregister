<?php

/**
 * Saving a stream of objects in batches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;

/**
 * The streaming bulk save.
 *
 * Every method is described on the implementation of SaveObjectInterface.
 */
interface SaveObjectStreamingInterface {

	/**
	 * Streaming bulk-upsert primitive — closes 2c on the
	 * `reference-existence-validation` change.
	 *
	 * Iterates `$rows` one-at-a-time through the standard
	 * `saveObject()` write path (NOT through MagicMapper's
	 * ultraFastBulkSave) so the request-scoped reference-validation
	 * cache is engaged for every row. The cache reduces per-row
	 * reference checks to O(1) lookup against the in-memory map for
	 * the second-and-subsequent occurrences of any given target UUID,
	 * eliminating the N×M database round-trips that the unstreamed
	 * bulk path incurs.
	 *
	 * The returned `BatchOperationStatus` aggregates per-row
	 * outcomes (created/updated/unchanged/failed) plus reference-
	 * cache hit/miss counters, suitable for surfacing as a job
	 * dashboard entry, a streaming response body, or telemetry.
	 *
	 * Failure isolation: per-row exceptions are caught and recorded
	 * on the status; the batch continues. Callers that need
	 * fail-fast semantics can iterate the `failed` array on the
	 * returned status and abort early.
	 *
	 * Out of scope (this is the prerequisite, not the feature):
	 * async dispatch of the streaming loop. Async post-save
	 * re-validation is sequenced after this primitive lands and is
	 * tracked separately.
	 *
	 * @param StreamingSave $save The register and schema context of the batch, its rows (each the shape
	 *                            `saveObject` accepts) and an optional pre-existing status for callers
	 *                            that accumulate across multiple calls.
	 *
	 * @return BatchOperationStatus
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 */
	public function saveObjectsStreaming(StreamingSave $save): BatchOperationStatus;
}//end interface
