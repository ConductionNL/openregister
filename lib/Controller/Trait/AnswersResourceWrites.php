<?php

/**
 * OpenRegister answers for a refused or failed resource write
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Trait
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

namespace OCA\OpenRegister\Controller\Trait;

use Doctrine\DBAL\Exception as DbalException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DbException;
use Throwable;

/**
 * The answers of the plain resource controllers (configurations, applications,
 * agents, mappings) when a write cannot be done: 400 naming a missing required
 * field before the database is asked, 404 for an id that does not exist, and
 * 400 for any other failure without the database's own message (it names
 * tables and columns).
 *
 * @spec openspec/specs/api-test-coverage/spec.md#requirement-newman-collection-per-api-resource-group-with-full-crud-lifecycle
 */
trait AnswersResourceWrites
{

	/**
	 * A 400 for the first required field that is absent or empty, or null when all are there.
	 *
	 * @param array<string, mixed> $data   The request data.
	 * @param array<int, string>   $fields The required fields.
	 *
	 * @return JSONResponse|null
	 */
	private function missingField(array $data, array $fields): JSONResponse|null {
		foreach ($fields as $field) {
			$value = $data[$field] ?? null;
			if ($value === null || (is_string($value) === true && trim($value) === '')) {
				return new JSONResponse(data: ['error' => $field.' is required', 'field' => $field], statusCode: 400);
			}
		}

		return null;
	}//end missingField()

	/**
	 * The answer for a write that threw: 404 when the id does not exist, otherwise 400 with a non-database message.
	 *
	 * @param Throwable $error The failure.
	 * @param string    $noun  The resource, capitalised ("Agent").
	 * @param string    $verb  The write ("update").
	 *
	 * @return JSONResponse
	 */
	private function writeFailed(Throwable $error, string $noun, string $verb): JSONResponse {
		$answer = $this->writeFailedWithoutDetail(error: $error, noun: $noun, verb: $verb);
		if ($answer->getStatus() === 404 || $this->isDatabaseError(error: $error) === true || $error->getMessage() === '') {
			return $answer;
		}

		return new JSONResponse(data: ['error' => $answer->getData()['error'].': '.$error->getMessage()], statusCode: 400);
	}//end writeFailed()

	/**
	 * The answer for a write that threw, without the failure's message: 404 when the id does not exist, otherwise 400.
	 *
	 * @param Throwable $error The failure.
	 * @param string    $noun  The resource, capitalised ("Agent").
	 * @param string    $verb  The write ("delete").
	 *
	 * @return JSONResponse
	 */
	private function writeFailedWithoutDetail(Throwable $error, string $noun, string $verb): JSONResponse {
		if ($error instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => $noun.' not found'], statusCode: 404);
		}

		return new JSONResponse(data: ['error' => 'Failed to '.$verb.' '.strtolower($noun)], statusCode: 400);
	}//end writeFailedWithoutDetail()

	/**
	 * Whether the failure, or one it wraps, came from the database.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return bool
	 */
	private function isDatabaseError(Throwable $error): bool {
		for ($current = $error; $current !== null; $current = $current->getPrevious()) {
			if ($current instanceof DbException || $current instanceof DbalException) {
				return true;
			}
		}

		return false;
	}//end isDatabaseError()
}//end trait
