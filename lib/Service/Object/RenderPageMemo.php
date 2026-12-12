<?php

/**
 * RenderPageMemo
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * What RenderObject remembers for the page it is rendering, so every row of a list
 * is served from one query instead of one per row.
 *
 * RenderObject replaces it with a fresh memo when a page render ends. It never
 * leaves RenderObject.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class RenderPageMemo {

	/**
	 * Transient cache of lightweight file IDs keyed by entity UUID.
	 *
	 * @var array<string, int[]>|null
	 *
	 * Populated by renderEntities() before its per-entity loop so renderEntity()
	 * does not need to issue one FileMapper query per row when extend does NOT
	 * cover `\@self.files`. Reset to null after the loop. When null, renderEntity
	 * falls back to a single-UUID FileMapper call.
	 */
	public ?array $batchFileIds = null;

	/**
	 * Request-scoped cache of formatted file objects keyed by (string) fileid (PERF-1).
	 *
	 * Populated by renderEntities() (batch) before the per-entity loop so that
	 * renderFileProperties()/getFileObject() do not issue one FileMapper query per
	 * file per row. getFileObject() also back-fills this cache on the single-object
	 * path. Reset after the page loop.
	 *
	 * @var array<string, array|null>
	 */
	public array $fileObjects = [];

	/**
	 * Request-scoped cache of file tag-name lists keyed by (string) fileid (PERF-1).
	 *
	 * @var array<string, array<int, string>>
	 */
	public array $fileTags = [];

	/**
	 * Page-scoped ids of the files in each object's own folder, keyed by object UUID.
	 *
	 * Filled before a page render and cleared after it, so a single render
	 * always reads the folder as it is now.
	 *
	 * @var array<string, array<int, int>>
	 */
	public array $ownFileIds = [];

	/**
	 * The extended objects of the page render in progress; null when no page render is (PERF-8).
	 *
	 * Set by renderPage() around its per-entity loop. While it is set,
	 * extendObject() skips its per-entity preloadObjects() call and relies on
	 * the warm page-level batch preload already in RenderObject::$objectsCache,
	 * avoiding duplicate UUID collection + preload work for every row
	 * (pageRenderActive()).
	 *
	 * It also holds each extended object rendered so far, by uuid, depth and
	 * cycle state: a list extends the same few objects on every row (100
	 * cases, one case type), and an extended object with nothing further to
	 * extend renders the same for every row of the page, so the first
	 * rendering is kept for the rest of the page. A single read renders as
	 * before.
	 *
	 * @var array<string, array>|null
	 */
	public ?array $extendedRenders = null;

	/**
	 * The uuids of the page being rendered whose watcher counts are not asked yet.
	 *
	 * Set by renderRows(), asked in one go by the first row whose reader may see a
	 * count, then emptied; null outside a page render.
	 *
	 * @var list<string>|null
	 */
	public ?array $watchCountUuids = null;

	/**
	 * The translation completeness of a page's rows, asked once per schema before the first row renders.
	 *
	 * Keyed by object uuid; each entry holds the schema id it was counted
	 * against and the completeness. Null outside a page render, and a row
	 * that is not in it (an extended object, a schema the prime could not
	 * resolve) asks per row as a single read does.
	 *
	 * @var array<string, array{schema: int|null, completeness: array}>|null
	 */
	public ?array $completeness = null;

	/**
	 * The external rows that extended object-source references named during the page render, found or absent.
	 *
	 * Keyed by provider, register, target schema, source config and raw key;
	 * only filled while a page render is in progress.
	 *
	 * @var array<string, \OCA\OpenRegister\Db\ObjectEntity|null>
	 */
	public array $sourceRows = [];

	/**
	 * The registry subscription state of a page's rows, asked in one query before the first row renders.
	 *
	 * Keyed by object uuid; null for a row of a registry schema without a
	 * subscription row. Null outside a page render, and a row that is not in
	 * it (an extended object, a schema the prime could not resolve) asks per
	 * row as a single read does.
	 *
	 * @var array<string, array<string, mixed>|null>|null
	 */
	public ?array $registryStates = null;

	/**
	 * The translation sidecar statuses of a page's rows in the served language, asked once before the first row renders.
	 *
	 * Holds the language they were asked in and the statuses by object uuid and
	 * property; every row of the page has an entry, empty when it has no stored
	 * translation. Null outside a page render or when the caller did not ask for
	 * the language meta; a row that is not in it asks per property as a single read does.
	 *
	 * @var array{language: string, rows: array<string, array<string, string>>}|null
	 */
	public ?array $sidecarStatuses = null;

	/**
	 * The uuids of the page being rendered whose read state is not asked yet.
	 *
	 * Set by renderPage(), asked in one go by the first row with a signed-in
	 * reader, then emptied; null outside a page render.
	 *
	 * @var list<string>|null
	 */
	public ?array $unreadUuids = null;
}//end class
