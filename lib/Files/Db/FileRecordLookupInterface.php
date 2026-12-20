<?php

/**
 * Finding the file record of a Nextcloud file, and the object that owns it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;

/**
 * File records by file id, created on demand, and the owning object's uuid.
 *
 * Every method is described on the implementation of FileMapperInterface.
 */
interface FileRecordLookupInterface extends FileOwnerLookupInterface {

	/**
	 * Find an OR-side `File` row by its Nextcloud `filecache.fileid`.
	 *
	 * @param int $fileId The Nextcloud filecache fileid to look up.
	 *
	 * @return File|null The OR-side metadata row, or null when no row exists yet.
	 */
	public function findByFileId(int $fileId): ?File;

	/**
	 * Find or lazily create an OR-side `File` row for the given
	 * Nextcloud `filecache.fileid`. Useful when a write path
	 * (set description, increment download_count, acquire lock)
	 * needs an entity to mutate but the row may not exist yet.
	 *
	 * @param int $fileId The Nextcloud filecache fileid.
	 *
	 * @return File The persisted entity (existing or freshly created).
	 */
	public function findOrCreateByFileId(int $fileId): File;

	/**
	 * Bulk fetch OR-side `File` rows for a list of Nextcloud fileids.
	 * One round trip vs. N+1.
	 *
	 * @param int[] $fileIds The Nextcloud filecache fileids to look up.
	 *
	 * @return array<int, File> Map of fileId => File for rows that exist.
	 */
	public function findByFileIds(array $fileIds): array;

	/**
	 * Resolve the owning object's UUID for a Nextcloud `filecache.fileid`.
	 *
	 * Inverse of the {@see getFilesForObject()} fallback path: an object's attached
	 * files live under a folder node whose `filecache.name` equals the object's UUID.
	 * This looks up the file's parent folder and returns that folder's name.
	 *
	 * Best-effort only: an object with an explicit `folder` property pointing at a
	 * node whose name is NOT the object UUID (e.g. a manually re-parented folder)
	 * will not resolve here. Callers MUST treat a `null` return as "no owning object
	 * found" and skip silently rather than error — this mirrors the same convention
	 * `getFilesForObject()` already relies on for its own fallback path.
	 *
	 * SECURITY BOUNDARY: this join is intentionally NOT scoped by storage / tenant /
	 * owner — `filecache.fileid` is globally unique across all storages and any
	 * returned UUID is treated as an *unauthenticated candidate*. The RBAC /
	 * multitenancy safety net lives ONE layer up in
	 * {@see ContentSearchHandler::resolveOwningObject()}, which passes the UUID to
	 * `MagicMapper::find($uuid, _rbac: $callerRbac, _multitenancy: $callerMultitenancy)`.
	 * Those flags are propagated from the outer caller (see
	 * `QueryHandler::searchObjectsPaginatedDatabase`) and default to `true` on the
	 * ContentSearchHandler entry point. **When the outer caller opts out of either
	 * flag** (system contexts, batch jobs, some test paths using
	 * `searchObjectsPaginatedDatabase(_rbac: false, _multitenancy: false)`) **this
	 * method's join becomes an unbounded read across tenants and the caller must
	 * supply its own scope guard** — the built-in safety net collapses. Do NOT
	 * reuse this method in contexts that bypass the follow-up `MagicMapper::find()`
	 * call OR that call it with the RBAC/multitenancy flags disabled, or a
	 * low-privileged user could probe cross-tenant chunk-content by guessing
	 * monotonic fileids. Defence-in-depth (join in `oc_storages` and filter to
	 * accessible storages up-front) is a follow-up if we ever call this from a
	 * hotter path or expose it to callers that opt out of RBAC.
	 *
	 * @param int $fileId The Nextcloud filecache fileid to resolve.
	 *
	 * @return string|null The owning object's UUID, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function findOwningObjectUuid(int $fileId): ?string;
}//end interface
