<?php

/**
 * DbalWriteException — a write failure against an external database carrying
 * the HTTP status and a SANITIZED, client-safe message.
 *
 * Constraint violations raised by the external database map onto 4xx statuses
 * (unique/foreign-key → 409, not-null/check/data errors → 422); the message
 * names only the constraint CLASS — never SQL fragments, table internals, DSNs
 * or credentials. The underlying DBAL exception travels as `previous` so the
 * middleware can log it server-side.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ExternalDatabaseFailureInterface;
use RuntimeException;
use Throwable;

/**
 * Sanitized, status-carrying write failure against an external database.
 */
class DbalWriteException extends RuntimeException implements ExternalDatabaseFailureInterface {

	/**
	 * The sanitized message and HTTP status per constraint SQLSTATE.
	 *
	 * @var array<string, array{0: string, 1: int}>
	 */
	private const CONSTRAINT_STATES = [
		'23505' => ['A unique constraint on the external table was violated.', 409],
		'23503' => ['A foreign-key constraint on the external table was violated.', 409],
		'23502' => ['A required (not-null) column on the external table was not provided.', 422],
		'23514' => ['A check constraint on the external table was violated.', 422],
	];

	/**
	 * The HTTP status this failure should surface as.
	 *
	 * @var integer
	 */
	private int $statusCode;

	/**
	 * Constructor.
	 *
	 * @param string $message A sanitized, client-safe message (never a secret or SQL).
	 * @param int $statusCode The HTTP status (400/409/422/502/503).
	 * @param Throwable|null $previous The underlying DBAL exception, if any.
	 *
	 * @return void
	 */
	public function __construct(string $message, int $statusCode = 422, ?Throwable $previous = null) {
		parent::__construct(message: $message, code: 0, previous: $previous);
		$this->statusCode = $statusCode;
	}//end __construct()

	/**
	 * The HTTP status this failure should surface as.
	 *
	 * @return int The status code.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function getStatusCode(): int {
		return $this->statusCode;
	}//end getStatusCode()

	/**
	 * What failed against the external database.
	 *
	 * @return string Always `write`.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function operation(): string {
		return 'write';
	}//end operation()

	/**
	 * Translate a driver SQLSTATE into a sanitized write exception.
	 *
	 * @param string $sqlState The five-character SQLSTATE (empty when unknown).
	 * @param Throwable|null $previous The underlying DBAL exception.
	 *
	 * @return self The mapped exception.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public static function fromSqlState(string $sqlState, ?Throwable $previous = null): self {
		[$message, $status] = (self::CONSTRAINT_STATES[$sqlState] ?? self::unlistedState(sqlState: $sqlState));
		return new self($message, $status, $previous);
	}//end fromSqlState()

	/**
	 * The message and status for a SQLSTATE that names no constraint: a data exception
	 * (class 22) is the caller's value, anything else is the external database's own failure.
	 *
	 * @param string $sqlState The five-character SQLSTATE (empty when unknown).
	 *
	 * @return array{0: string, 1: int} The sanitized message and the HTTP status.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private static function unlistedState(string $sqlState): array {
		if (str_starts_with($sqlState, '22') === true) {
			return ['A value did not match the external column type.', 422];
		}

		return ['The external database rejected the write.', 502];
	}//end unlistedState()
}//end class
