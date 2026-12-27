<?php

/**
 * OpenRegister Schema Import — ReimportAnswer.
 *
 * Answers POST /api/schemas/{id}/reimport for a provider-imported schema in the error model of the schema providers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;

/**
 * The HTTP answer of a provider reimport: status and body, failures included.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class ReimportAnswer {

	/**
	 * Constructor.
	 *
	 * @param SourceReimport $reimport The reimport.
	 */
	public function __construct(
		private readonly SourceReimport $reimport,
	) {
	}//end __construct()

	/**
	 * The answer for a schema imported from a provider; null for any other schema.
	 *
	 * @param Schema               $schema The imported schema.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null The answer, or null when the dialect path applies.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function forSchema(Schema $schema, array $params): ?array {
		$provider = ((($schema->getConfiguration() ?? [])['importSource'] ?? [])['provider'] ?? null);
		if (is_string($provider) === false) {
			return null;
		}

		return $this->answer(schema: $schema, params: $params);
	}//end forSchema()

	/**
	 * Answer a reimport request in the error model of the schema providers.
	 *
	 * @param Schema               $schema The provider-imported schema.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function answer(Schema $schema, array $params): array {
		try {
			return $this->reimport->reimport(schema: $schema, request: new ReimportRequest(params: $params));
		} catch (InvalidArgumentException $e) {
			return ['status' => 400, 'body' => ['error' => 'invalid_request', 'message' => $e->getMessage(), 'detail' => ['field' => 'changeNotice']]];
		} catch (SchemaFetchException $e) {
			return ['status' => $e->httpStatus, 'body' => $e->toArray()];
		} catch (SchemaImportException $e) {
			return ['status' => $e->getHttpStatus(), 'body' => (new SourceUpdateFailure())->body(exception: $e)];
		}
	}//end answer()

}//end class
