<?php

/**
 * The answer to an object write that failed for a reason no write route recognises.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Doctrine\DBAL\Exception\RetryableException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableBusyException;
use OCA\OpenRegister\Exception\DatabaseConstraintException;
use OCA\OpenRegister\Exception\DatabaseErrorChain;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A 403 with the refusal's own message; with a database error in its chain, the
 * generic constraint sentence instead, and the original goes to the log.
 *
 * A database error is a failed save, not a refusal, so it never answers 403:
 * a constraint violation answers 409, a deadlock, lock wait or table still
 * being built answers 503 with Retry-After, and anything else 500.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class WriteFailureAnswer {

	/**
	 * SQLSTATEs of failures that succeed when retried: serialization failure,
	 * deadlock, lock not available, statement timeout.
	 */
	private const TRANSIENT_STATES = ['40001', '40P01', '55P03', '57014'];

	/**
	 * The sentence of a transient failure.
	 */
	private const BUSY = 'The object could not be saved because the database is busy. Please try again.';

	/**
	 * Seconds a client waits before retrying a transient failure.
	 */
	private const RETRY_AFTER = '1';

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Receives the database error the client is not shown.
	 */
	public function __construct(private readonly LoggerInterface $logger) {
	}//end __construct()

	/**
	 * The response for an unrecognised write failure.
	 *
	 * @param \Exception $exception The failure.
	 *
	 * @return JSONResponse The 403 refusal, or the 409, 503 or 500 of a failed save.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function respond(\Exception $exception): JSONResponse {
		if (self::inChain(failure: $exception, class: MagicTableBusyException::class) === true) {
			return $this->busy();
		}

		$database = self::databaseCause(failure: $exception);
		if ($database === null) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 403);
		}

		$this->logger->error(
			message: '[ObjectsController] Object write failed in the database',
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $exception]
		);

		return $this->failedSave(database: $database);
	}//end respond()

	/**
	 * The database failure in the chain, or the failure itself when only its message names an SQLSTATE.
	 *
	 * A wrapper that rethrew only the driver's message still carries its
	 * SQLSTATE; that text names tables and row values, so it is answered like
	 * any other database failure and never handed to the client.
	 *
	 * @param \Exception $failure The failure.
	 *
	 * @return \Exception|null The database failure, or null when there is none.
	 *
	 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
	 */
	private static function databaseCause(\Exception $failure): ?\Exception {
		$cause = DatabaseErrorChain::causeOf(failure: $failure);
		if ($cause === null && DatabaseErrorChain::sqlState(failure: $failure) !== null) {
			return $failure;
		}

		return $cause;
	}//end databaseCause()

	/**
	 * The answer to a save the database refused: 503 when retrying helps, 409 for a constraint, else 500.
	 *
	 * @param \Exception $database The database error in the failure's chain.
	 *
	 * @return JSONResponse The 503, 409 or 500.
	 */
	private function failedSave(\Exception $database): JSONResponse {
		$state = DatabaseErrorChain::sqlState(failure: $database);
		if (self::isTransient(database: $database, state: $state) === true) {
			return $this->busy();
		}

		$constraint = DatabaseConstraintException::fromDatabaseException(dbException: $database, entityType: 'object');
		$status     = 500;
		if ($state !== null && str_starts_with($state, '23') === true) {
			$status = $constraint->getHttpStatusCode();
		}

		return new JSONResponse(data: ['error' => $constraint->getMessage()], statusCode: $status);
	}//end failedSave()

	/**
	 * Whether the failure succeeds when retried: a deadlock, lock wait, serialization failure or timeout.
	 *
	 * @param Throwable   $database The database error.
	 * @param string|null $state    Its SQLSTATE.
	 *
	 * @return bool True when a retry can succeed.
	 */
	private static function isTransient(Throwable $database, ?string $state): bool {
		return in_array($state, self::TRANSIENT_STATES, true) === true || self::inChain(failure: $database, class: RetryableException::class) === true;
	}//end isTransient()

	/**
	 * The 503 of a failure that succeeds when retried.
	 *
	 * @return JSONResponse The 503 with Retry-After.
	 */
	private function busy(): JSONResponse {
		return new JSONResponse(data: ['error' => self::BUSY], statusCode: 503, headers: ['Retry-After' => self::RETRY_AFTER]);
	}//end busy()

	/**
	 * Whether an exception of the class is in the failure's chain.
	 *
	 * @param Throwable    $failure The failure.
	 * @param class-string $class   The exception class.
	 *
	 * @return bool True when the chain holds one.
	 */
	private static function inChain(Throwable $failure, string $class): bool {
		for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof $class) {
				return true;
			}
		}

		return false;
	}//end inChain()
}//end class
