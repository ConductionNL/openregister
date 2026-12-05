<?php

/**
 * OpenRegister answers for a refused or failed resource write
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

use Doctrine\DBAL\Exception as DbalException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DbException;
use Throwable;

/**
 * The answers of the plain resource controllers (sources, configurations,
 * applications, agents, mappings) when a write cannot be done: 400 naming a
 * missing required field before the database is asked, 404 for an id that
 * does not exist, and 400 for any other failure without the database's own
 * message (it names tables and columns).
 *
 * @spec openspec/specs/api-test-coverage/spec.md#requirement-newman-collection-per-api-resource-group-with-full-crud-lifecycle
 */
final class ResourceWriteAnswers {
	/**
	 * A 400 for the first required field that is absent or empty, or null when all are there.
	 *
	 * @param array<string, mixed> $data   The request data.
	 * @param array<int, string>   $fields The required fields.
	 *
	 * @return JSONResponse|null
	 */
	public static function missingField(array $data, array $fields): ?JSONResponse {
		foreach ($fields as $field) {
			$value = $data[$field] ?? null;
			if ($value === null || (is_string($value) === true && trim($value) === '')) {
				return new JSONResponse(data: ['error' => $field.' is required', 'field' => $field], statusCode: 400);
			}
		}

		return null;
	}//end missingField()

	/**
	 * The answer for a write that threw: 404 when the id does not exist, otherwise 400.
	 *
	 * @param Throwable $error      The failure.
	 * @param string    $noun       The resource, capitalised ("Source").
	 * @param string    $verb       The write ("update").
	 * @param bool      $withDetail Whether a non-database message is appended.
	 *
	 * @return JSONResponse
	 */
	public static function failed(Throwable $error, string $noun, string $verb, bool $withDetail=true): JSONResponse {
		if ($error instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => $noun.' not found'], statusCode: 404);
		}

		$message = 'Failed to '.$verb.' '.strtolower($noun);
		if ($withDetail === true && self::isDatabaseError(error: $error) === false && $error->getMessage() !== '') {
			$message .= ': '.$error->getMessage();
		}

		return new JSONResponse(data: ['error' => $message], statusCode: 400);
	}//end failed()

	/**
	 * Whether the failure, or one it wraps, came from the database.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return bool
	 */
	private static function isDatabaseError(Throwable $error): bool {
		for ($current = $error; $current !== null; $current = $current->getPrevious()) {
			if ($current instanceof DbException || $current instanceof DbalException) {
				return true;
			}
		}

		return false;
	}//end isDatabaseError()
}//end class
