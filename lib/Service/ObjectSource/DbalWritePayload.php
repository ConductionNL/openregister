<?php

/**
 * Checks a write to a database source and translates its driver errors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Exception\DriverException;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;

/**
 * The write checks of the database object source, kept apart from the
 * provider that runs the statements: which payload properties may be written,
 * the id pairs a write addresses, and the sanitized error a failed write gives.
 *
 * Stateless: every answer depends on its arguments only.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalWritePayload {

	/**
	 * Restrict a write payload to introspected scalar columns.
	 *
	 * The synthetic `id` key and `@self` metadata are stripped; any remaining
	 * property that is not an introspected column is rejected — never silently
	 * dropped (consistent with validation strictness).
	 *
	 * @param array<string, mixed> $data The validated object data.
	 * @param array<int, string> $columns The scalar column allowlist.
	 *
	 * @return array<string, mixed> The column => value map to write.
	 *
	 * @throws DbalWriteException When the payload names a non-column property (400).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function writeValues(array $data, array $columns): array {
		unset($data['id'], $data['@self']);

		$values = [];
		foreach ($data as $property => $value) {
			$property = (string)$property;
			self::assertColumn(property: $property, columns: $columns);
			self::assertScalar(property: $property, value: $value);
			$values[$property] = $value;
		}

		return $values;
	}//end writeValues()

	/**
	 * Refuse a write property that is not an introspected column.
	 *
	 * @param string             $property The property.
	 * @param array<int, string> $columns  The scalar column allowlist.
	 *
	 * @return void
	 *
	 * @throws DbalWriteException When the property is not a column (400).
	 */
	private static function assertColumn(string $property, array $columns): void {
		if (in_array($property, $columns, true) === false) {
			throw new DbalWriteException(
				sprintf('Property "%s" is not a column of the external table.', $property),
				400
			);
		}
	}//end assertColumn()

	/**
	 * Refuse a write value that is neither null nor scalar.
	 *
	 * @param string $property The property.
	 * @param mixed  $value    The value.
	 *
	 * @return void
	 *
	 * @throws DbalWriteException When the value is not scalar (400).
	 */
	private static function assertScalar(string $property, mixed $value): void {
		if ($value !== null && is_scalar($value) === false) {
			throw new DbalWriteException(
				sprintf('Property "%s" must be a scalar value.', $property),
				400
			);
		}
	}//end assertScalar()

	/**
	 * The id pairs of a write, refusing a composite id whose part count differs from the key's.
	 *
	 * @param array<int, string> $idColumns The id column(s) (single or composite).
	 * @param string             $id        The object id (composite ids are separator-joined).
	 *
	 * @return array<int, array{0: string, 1: string}> The pairs, in column order.
	 *
	 * @throws DbalWriteException When a composite id does not match the key's shape.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function writeIdPairs(array $idColumns, string $id): array {
		$parts = explode(DatabaseIntrospectionService::COMPOSITE_ID_SEPARATOR, $id);
		if (count($idColumns) !== 1 && count($parts) !== count($idColumns)) {
			throw new DbalWriteException('The object id does not match the table\'s composite key shape.', 400);
		}

		return (new DbalSourceConfig())->idPairs(idColumns: $idColumns, id: $id);
	}//end writeIdPairs()

	/**
	 * Translate a DBAL write error into a sanitized, status-carrying exception.
	 *
	 * @param DbalException $exception The driver exception.
	 *
	 * @return DbalWriteException The sanitized exception (never contains SQL or secrets).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DbalWriteException is built through its named constructor.
	 */
	public function translateWriteError(DbalException $exception): DbalWriteException {
		// Doctrine's typed constraint exceptions are platform-independent
		// (SQLite reports the generic SQLSTATE 23000 for every constraint
		// class); prefer them over raw SQLSTATE inspection. The generic
		// constraint class comes last: the others extend it.
		foreach (self::constraintErrors() as [$class, $message, $status]) {
			if ($exception instanceof $class === true) {
				return new DbalWriteException($message, $status, $exception);
			}
		}

		$sqlState = '';
		if ($exception instanceof DriverException === true) {
			$sqlState = (string)($exception->getSQLState() ?? '');
		}

		return DbalWriteException::fromSqlState(sqlState: $sqlState, previous: $exception);
	}//end translateWriteError()

	/**
	 * Typed constraint errors and the sanitized message and status each maps to.
	 *
	 * Checked in order: the generic constraint class is last because the others extend it.
	 *
	 * @return array<int, array{0: class-string, 1: string, 2: int}>
	 */
	private static function constraintErrors(): array {
		return [
			[\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class, 'A unique constraint on the external table was violated.', 409],
			[\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException::class, 'A foreign-key constraint on the external table was violated.', 409],
			[\Doctrine\DBAL\Exception\NotNullConstraintViolationException::class, 'A required (not-null) column on the external table was not provided.', 422],
			[\Doctrine\DBAL\Exception\ConstraintViolationException::class, 'A constraint on the external table was violated.', 422],
		];
	}//end constraintErrors()
}//end class
