<?php

/**
 * OpenRegister BulkTableIds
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The id checks of the whole-table deletions: a schema or register id must be numeric
 * and name a schema or register that exists. Each check answers 400 or 404, or null
 * when the id is fine.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class BulkTableIds {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemas   Finds a schema, to answer 404 for a missing one.
	 * @param RegisterMapperInterface $registers Finds a register, to answer 404 for a missing one.
	 */
	public function __construct(
		private SchemaMapperInterface $schemas,
		private RegisterMapperInterface $registers,
	) {
	}//end __construct()

	/**
	 * Refuse a schema id that is not numeric or names no schema.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return JSONResponse|null 400 for a non-numeric id, 404 for a missing schema, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function schemaRefusal(string $schema): ?JSONResponse {
		if (is_numeric($schema) === false) {
			return BulkTableRefusals::invalidId(what: 'schema');
		}

		return $this->schemaNotFound(schemaId: (int)$schema);
	}//end schemaRefusal()

	/**
	 * Refuse a register id that is not numeric or names no register.
	 *
	 * @param string $register The register id.
	 *
	 * @return JSONResponse|null 400 for a non-numeric id, 404 for a missing register, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function registerRefusal(string $register): ?JSONResponse {
		if (is_numeric($register) === false) {
			return BulkTableRefusals::invalidId(what: 'register');
		}

		try {
			$this->registers->find((int)$register);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => 'Register not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end registerRefusal()

	/**
	 * A 404 answer when the schema does not exist.
	 *
	 * @param int|string $schemaId The schema id.
	 *
	 * @return JSONResponse|null The 404, or null when the schema exists.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function schemaNotFound(int|string $schemaId): ?JSONResponse {
		try {
			$this->schemas->find($schemaId);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end schemaNotFound()
}//end class
