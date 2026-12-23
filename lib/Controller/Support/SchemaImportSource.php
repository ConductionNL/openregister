<?php

/**
 * The imported schema and its source merge behind the schema reimport action
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportAnswer;
use OCA\OpenRegister\Service\SchemaImport\Check\ReimportRequest;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\SchemaImportServiceInterface;
use OCA\OpenRegister\Service\SchemaImport\SourceUpdate;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Looks up an imported schema and computes its merge with the recorded source.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class SchemaImportSource {
	/**
	 * Constructor.
	 *
	 * @param SchemaImportServiceInterface $importService     Standards import orchestrator.
	 * @param SchemaMapperInterface        $schemaMapper      Schema persistence.
	 * @param ReimportAnswer|null          $providerReimport  Reimport through the schema provider a schema was imported from.
	 */
	public function __construct(
		private readonly SchemaImportServiceInterface $importService,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ?ReimportAnswer $providerReimport,
	) {
	}//end __construct()

	/**
	 * The import options a request carries.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ImportOptions The options.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ImportOptions is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function importOptions(array $params): ImportOptions {
		return ImportOptions::fromArray($params);
	}//end importOptions()

	/**
	 * The schema, when it exists and was imported from a standard.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema, or a 404/422 refusal.
	 */
	public function importedSchema(int $id): Schema|JSONResponse {
		try {
			$schema = $this->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		if (is_array($this->importSourceOf(schema: $schema)) === false) {
			return new JSONResponse(
				['error' => 'This schema was not imported from a standard; nothing to update from.'],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $schema;
	}//end importedSchema()

	/**
	 * The provider reimport's answer for a provider-imported schema, else the dialect merge.
	 *
	 * @param Schema $schema The imported schema.
	 * @param array<string, mixed> $params The request parameters.
	 * @param mixed $resolveConflicts The conflicts the caller confirmed.
	 *
	 * @return array<string, mixed>|JSONResponse The merge result, or the answer to return.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function providerOrSourceDiff(Schema $schema, array $params, mixed $resolveConflicts): array|JSONResponse {
		$viaProvider = $this->providerReimport?->forSchema(schema: $schema, params: $params);
		if ($viaProvider !== null) {
			return new JSONResponse($viaProvider['body'], $viaProvider['status']);
		}

		return $this->sourceDiff(schema: $schema, resolveConflicts: $resolveConflicts);
	}//end providerOrSourceDiff()

	/**
	 * The recorded import source of a schema, if any.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return mixed The `importSource` configuration entry, or null.
	 */
	private function importSourceOf(Schema $schema): mixed {
		return (($schema->getConfiguration() ?? [])['importSource'] ?? null);
	}//end importSourceOf()

	/**
	 * The three-way merge of the schema with its source, honouring the confirmed conflicts.
	 *
	 * @param Schema $schema The imported schema.
	 * @param mixed $resolveConflicts The conflicts the caller confirmed.
	 *
	 * @return array<string, mixed>|JSONResponse The merge result, or the import failure.
	 */
	private function sourceDiff(Schema $schema, mixed $resolveConflicts): array|JSONResponse {
		$confirmed = new ReimportRequest(params: ['resolvedConflicts' => $resolveConflicts]);

		try {
			return $this->importService->previewUpdateFromSource(
				update: new SourceUpdate(
					importSource: $this->importSourceOf(schema: $schema),
					currentProperties: $schema->getProperties(),
					resolvedConflicts: $confirmed->resolvedConflicts
				)
			);
		} catch (SchemaImportException $e) {
			return new JSONResponse(['error' => $e->getMessage()], $e->getHttpStatus());
		}
	}//end sourceDiff()
}//end class
