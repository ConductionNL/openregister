<?php

/**
 * MagicQualityEnvelopeWrite
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Writes an object's `_quality` column while it is still empty, without firing an object event.
 *
 * The quality envelope backfill copies a stored body score into the envelope. A normal
 * save fires ObjectUpdatingEvent, and QualityScoreOnSaveListener would then score the
 * object again, so the backfill writes the one column itself. The write only lands while
 * the column is still empty: an object saved in between keeps the envelope its save wrote.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class MagicQualityEnvelopeWrite {
	/**
	 * The quality envelope's column.
	 *
	 * @var string
	 */
	public const COLUMN = '_quality';

	/**
	 * The column that identifies an object.
	 *
	 * @var string
	 */
	public const UUID_COLUMN = '_uuid';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Write the envelope on the object's row while its envelope is empty.
	 *
	 * @param string               $tableName The object's magic table.
	 * @param string               $uuid      The object's UUID.
	 * @param array<string, mixed> $envelope  The envelope to write.
	 *
	 * @return bool Whether exactly one row took the envelope.
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function fillEmpty(string $tableName, string $uuid, array $envelope): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($tableName)
			->set(self::COLUMN, $qb->createNamedParameter(json_encode($envelope), IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq(self::UUID_COLUMN, $qb->createNamedParameter($uuid, IQueryBuilder::PARAM_STR)))
			->andWhere(self::empty(platform: $this->db->getDatabaseProvider(true)));

		return $qb->executeStatement() === 1;
	}//end fillEmpty()

	/**
	 * The condition "the envelope is empty" on a platform: NULL, or json null, [] or {}.
	 *
	 * @param string $platform The database provider, asked strictly.
	 *
	 * @return string
	 */
	private static function empty(string $platform): string {
		$column = self::COLUMN;

		return match ($platform) {
			IDBConnection::PLATFORM_POSTGRES => "({$column} IS NULL OR {$column}::jsonb IN ('null'::jsonb, '[]'::jsonb, '{}'::jsonb))",
			IDBConnection::PLATFORM_MYSQL => "({$column} IS NULL OR CAST({$column} AS JSON) IN "
				."(CAST('null' AS JSON), CAST('[]' AS JSON), CAST('{}' AS JSON)))",
			IDBConnection::PLATFORM_MARIADB => "({$column} IS NULL OR JSON_COMPACT({$column}) IN ('null', '[]', '{}'))",
			IDBConnection::PLATFORM_SQLITE => "({$column} IS NULL OR json({$column}) IN ('null', '[]', '{}'))",
			default => "({$column} IS NULL OR {$column} IN ('null', '[]', '{}'))",
		};
	}//end empty()
}//end class
