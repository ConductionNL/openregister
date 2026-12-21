<?php

/**
 * SchemaImportController — REST surface for importing register schemas from
 * external standards (Schema.org, GGM).
 *
 * Exposes discovery over the bundled snapshots, snapshot version info, the
 * import action (which persists the mapped schema and optionally associates it
 * with a register), and the guarded update-from-source action. Every method is
 * admin-gated by the Nextcloud framework default (no `@NoAdminRequired` /
 * `@PublicPage`): importing or re-importing a schema definition requires the
 * same authority as creating a schema, and the SecurityMiddleware rejects
 * non-admins before the controller runs.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\SchemaImportControllerServices;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\ImportedSchemaWriter;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use OCA\OpenRegister\Service\SchemaImport\SourceMergeApplier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for standards-based schema import.
 */
class SchemaImportController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * Standards import orchestrator.
	 *
	 * @var SchemaImportServiceInterface
	 */
	private readonly SchemaImportServiceInterface $importService;

	/**
	 * Stores the imported schema and applies its source merges.
	 *
	 * @var ImportedSchemaWriter
	 */
	private readonly ImportedSchemaWriter $writer;

	/**
	 * Applies a confirmed source merge, classified, versioned and logged (#4102).
	 *
	 * @var SourceMergeApplier
	 */
	private readonly SourceMergeApplier $merges;

	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request.
	 * @param SchemaImportControllerServices $services The schema import controller services.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		SchemaImportControllerServices $services,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->importService = $services->importService;
		$this->writer = $services->writer(logger: $logger);
		$this->merges = $services->merges();

	}//end __construct()

	/**
	 * Search importable types/objecttypes for a dialect over the bundled snapshot.
	 *
	 * @param string $dialect The dialect key (schema.org | ggm).
	 *
	 * @return JSONResponse The discovery results.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function types(string $dialect): JSONResponse {
		$query = (string)($this->request->getParam('q', ''));

		try {
			return new JSONResponse($this->importService->discover($dialect, $query));
		} catch (SchemaImportException $e) {
			return $this->importFailure(e: $e);
		}

	}//end types()

	/**
	 * The bundled snapshot version info for a dialect.
	 *
	 * @param string $dialect The dialect key.
	 *
	 * @return JSONResponse The snapshot info.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function snapshot(string $dialect): JSONResponse {
		try {
			return new JSONResponse($this->importService->snapshotInfo($dialect));
		} catch (SchemaImportException $e) {
			return $this->importFailure(e: $e);
		}

	}//end snapshot()

	/**
	 * Import a type/objecttype from a dialect's snapshot, persisting the
	 * resulting schema and optionally associating it with a register.
	 *
	 * @param string $dialect The dialect key (schema.org | ggm).
	 *
	 * @return JSONResponse The created schema, or a structured error.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function import(string $dialect): JSONResponse {
		$reference = $this->request->getParam('reference');
		if (is_string($reference) === false || $reference === '') {
			return new JSONResponse(['error' => 'A "reference" (type IRI / bare name / objecttype id) is required.'], Http::STATUS_BAD_REQUEST);
		}

		$options = $this->writer->optionsFrom(params: $this->request->getParams());

		try {
			$imported = $this->importService->import($dialect, $reference, $options);
		} catch (SchemaImportException $e) {
			return $this->importFailure(e: $e);
		}

		try {
			$schema = $this->writer->store(imported: $imported, registerId: $options->targetRegister);
		} catch (\Throwable $e) {
			return $this->failPersist(e: $e);
		}

		return new JSONResponse(['schema' => $schema->jsonSerialize(), 'unknownRequested' => $imported->unknownRequested()], Http::STATUS_CREATED);

	}//end import()

	/**
	 * Update an imported schema from its recorded source (three-way merge).
	 *
	 * Defaults to a non-mutating preview; pass `apply: true` to persist. When
	 * conflicts exist they must be confirmed per-property via
	 * `resolveConflicts: ["propName", ...]` or the apply is refused.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The classified diff (preview) or the updated schema.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter; renaming breaks route binding.
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function reimport(int $id): JSONResponse {
		$schema = $this->importedSchema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		$diff = $this->sourceDiff(schema: $schema);
		if ($diff instanceof JSONResponse) {
			return $diff;
		}

		$apply = filter_var($this->request->getParam('apply', false), FILTER_VALIDATE_BOOLEAN);
		if ($apply === false) {
			return new JSONResponse($this->previewPayload(diff: $diff));
		}

		return $this->applyConfirmed(schema: $schema, diff: $diff);

	}//end reimport()

	/**
	 * The schema, when it exists and was imported from a standard.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema, or a 404/422 refusal.
	 */
	private function importedSchema(int $id): Schema|JSONResponse {
		$schema = $this->writer->find(id: $id);
		if ($schema === null) {
			return new JSONResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		if (is_array($this->writer->importSourceOf(schema: $schema)) === false) {
			return new JSONResponse(
				['error' => 'This schema was not imported from a standard; nothing to update from.'],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $schema;
	}//end importedSchema()

	/**
	 * The three-way merge of the schema with its source, honouring the confirmed conflicts.
	 *
	 * @param Schema $schema The imported schema.
	 *
	 * @return array<string, mixed>|JSONResponse The merge result, or the import failure.
	 */
	private function sourceDiff(Schema $schema): array|JSONResponse {
		$update = $this->writer->sourceUpdateFor(schema: $schema, resolved: $this->request->getParam('resolveConflicts', []));

		try {
			return $this->importService->previewUpdateFromSource(update: $update);
		} catch (SchemaImportException $e) {
			return $this->importFailure(e: $e);
		}
	}//end sourceDiff()

	/**
	 * Apply a merge whose conflicts were all confirmed, or refuse it.
	 *
	 * @param Schema $schema The schema.
	 * @param array<string, mixed> $diff The merge result.
	 *
	 * @return JSONResponse The updated schema, a 409 for unresolved conflicts, or the 500.
	 */
	private function applyConfirmed(Schema $schema, array $diff): JSONResponse {
		if ($diff['applied'] === false) {
			return new JSONResponse(
				['error' => 'Unresolved conflicts. Confirm each conflicting property via "resolveConflicts" before applying.', 'conflicts' => $diff['conflicts']],
				Http::STATUS_CONFLICT
			);
		}

		try {
			$schema = $this->merges->apply(schema: $schema, diff: $diff);
		} catch (\Throwable $e) {
			return $this->failPersist(e: $e);
		}

		return new JSONResponse(['schema' => $schema->jsonSerialize(), 'applied' => $this->previewPayload(diff: $diff)]);
	}//end applyConfirmed()

	/**
	 * Shape the merge result for an API response (drops the merged map).
	 *
	 * @param array<string, mixed> $diff The merge result.
	 *
	 * @return array<string, mixed> The response-safe diff summary.
	 */
	private function previewPayload(array $diff): array {
		return [
			'added' => $diff['added'],
			'removed' => $diff['removed'],
			'changed' => $diff['changed'],
			'keptLocal' => $diff['keptLocal'],
			'conflicts' => $diff['conflicts'],
			'applied' => $diff['applied'],
		];

	}//end previewPayload()

	/**
	 * Answer a persistence failure.
	 *
	 * A typed failure answers through handleApiException() with its own
	 * status. Anything else is logged and answered 500; the exception message
	 * stays in the server log, never in the response body.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	private function failPersist(\Throwable $e): JSONResponse {
		if ($this->exceptionStatus(e: $e) !== null) {
			return $this->handleApiException(e: $e, context: 'Failed to persist the imported schema');
		}

		$this->logger->error(
			'[SchemaImportController] Failed to persist imported schema',
			['error' => $e->getMessage()]
		);
		return new JSONResponse(['error' => 'Failed to persist the imported schema'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failPersist()

	/**
	 * Map a standards-import failure onto its HTTP status.
	 *
	 * @param SchemaImportException $e The failure.
	 *
	 * @return JSONResponse The error response.
	 */
	private function importFailure(SchemaImportException $e): JSONResponse {
		return new JSONResponse(['error' => $e->getMessage()], $e->getHttpStatus());
	}//end importFailure()
}//end class
