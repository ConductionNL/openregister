<?php

/**
 * ConfigurationImportsInterface: one role of ConfigurationServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCA\OpenRegister\Db\Configuration;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Importing configuration: the uploaded JSON, a selective import, and the import jobs of an app.
 *
 * A role of {@see \OCA\OpenRegister\Service\ConfigurationServiceInterface}, which extends it.
 */
interface ConfigurationImportsInterface {

	/**
	 * Checks if the OpenConnector service is available from the container.
	 *
	 * @return bool True if the OpenConnector service is available, false otherwise.
	 * @throws \Psr\Container\ContainerExceptionInterface|\Psr\Container\NotFoundExceptionInterface
	 *
	 * @spec exclude Facade plumbing: peer-app presence probe (installed-apps check + container resolve), no standalone behavioral contract.
	 */
	public function hasOpenConnector(): bool;

	/**
	 * Gets the uploaded json from the request data and returns it as a PHP array.
	 * Will first try to find an uploaded 'file', then if an 'url' is present in the body,
	 * and lastly if a 'json' dump has been posted.
	 *
	 * @param array $data All request params
	 * @param array|null $uploadedFiles The uploaded files array
	 *
	 * @return JSONResponse|array A PHP array with the uploaded json data or a JSONResponse in case of an error
	 *
	 * @throws \Exception
	 * @throws \GuzzleHttp\Exception\GuzzleException
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-6
	 */
	public function getUploadedJson(array $data, ?array $uploadedFiles): array|JSONResponse;

	/**
	 * Import a remote configuration, whole or narrowed to a selection.
	 *
	 * The preview's import endpoint passes what the administrator picked; the
	 * hourly ConfigurationCheckJob passes an empty selection, which means the
	 * whole remote document (seed data included). The document is fetched
	 * fresh, narrowed with ImportSelection, and handed to the importer, which
	 * keeps its per-entity version gates (`force` stays false).
	 *
	 * The configuration then tracks every register, schema and object the
	 * import returned, next to what it already tracked. Only a whole import
	 * moves `localVersion` to the remote version: after a partial one the rest
	 * of the update must stay on offer.
	 *
	 * @param Configuration $configuration Configuration to import
	 * @param array $selection Selected `registers`/`schemas` slugs and `register:schema:slug` object keys; empty = all
	 *
	 * @return array Import results, keyed as importFromJson() returns them
	 *
	 * @throws \Exception When the remote document cannot be fetched or the import fails
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-selective-configuration-import-and-auto-update-must-import-what-they-name
	 */
	public function importConfigurationWithSelection(Configuration $configuration, array $selection): array;

	/**
	 * The recorded import jobs of an app id, oldest first.
	 *
	 * Only jobs that created at least one traceable object are recorded, so an
	 * empty list means there is nothing an app can remove by job; a setup
	 * wizard hides its "remove this example set" button then.
	 *
	 * @param string $appId The app id the imports ran under (e.g. `learniq.demo`).
	 *
	 * @return array<int, array{jobId: string, version: string, created: int, importedAt: string}>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-must-be-able-to-remove-the-objects-its-recorded-imports-created
	 */
	public function listImportJobs(string $appId): array;

	/**
	 * Soft-delete every object the recorded imports of an app id created.
	 *
	 * The call a setup wizard's "remove this example set" makes. It runs
	 * in-process and as a system operation, as importFromApp() did: the
	 * objects were written by the system, and an administrator's own RBAC on,
	 * say, an append-only schema must not stop the app removing its own
	 * example rows. WHO may remove is the calling app's decision; nothing
	 * routes here over HTTP.
	 *
	 * A job whose report has no errors is forgotten. A job with errors stays
	 * recorded, so the removal can be retried or finished with
	 * `occ openregister:objects:purge --import-job <id>`.
	 *
	 * @param string $appId The app id the imports ran under.
	 *
	 * @return array{appId: string, jobs: array<int, array<string, mixed>>, softDeleted: int, errors: array<int, array<string, string>>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext::run is the static scoped-elevation helper importFromApp() uses.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-app-must-be-able-to-remove-the-objects-its-recorded-imports-created
	 */
	public function softDeleteAppImports(string $appId): array;
}//end interface
