<?php

/**
 * TextSearchSql: the SQL of the stemmed full-text match.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Search
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * The tsvector and tsquery expressions the GIN indexes and the queries share.
 *
 * Stateless, so a store that only builds SQL does not reach into
 * TextSearchConfiguration, which reads app config and the database platform.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class TextSearchSql {

	/**
	 * The tsvector expression over one text column, as the GIN index and the query write it.
	 *
	 * @param string $config The configuration name, an identifier from {@see TextSearchConfiguration::active()}.
	 * @param string $column The quoted column reference.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function vector(string $config, string $column): string {
		return "to_tsvector('".$config."', COALESCE(CAST(".$column." AS TEXT), ''))";
	}//end vector()

	/**
	 * The tsvector expression over name, description and summary, as the GIN index and the query write it.
	 *
	 * @param string $config The configuration name, an identifier from {@see TextSearchConfiguration::active()}.
	 * @param string $prefix The table alias with its dot (`t.`), or empty for the index definition.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function metadataVector(string $config, string $prefix=''): string {
		$parts = [];
		foreach (['_name', '_description', '_summary'] as $column) {
			$parts[] = "COALESCE(CAST(".$prefix.$column." AS TEXT), '')";
		}

		return "to_tsvector('".$config."', ".implode(" || ' ' || ", $parts).")";
	}//end metadataVector()

	/**
	 * The functional GIN index a magic table carries for the stemmed metadata match.
	 *
	 * @param string $config        The configuration name, an identifier from {@see TextSearchConfiguration::active()}.
	 * @param string $tableName     The table name without the prefix; the index is named after it.
	 * @param string $fullTableName The table name with the prefix.
	 *
	 * @return string The `CREATE INDEX IF NOT EXISTS` statement.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function metadataIndexSql(string $config, string $tableName, string $fullTableName): string {
		return 'CREATE INDEX IF NOT EXISTS '.$tableName.'_tsv_idx ON '.$fullTableName
			.' USING GIN ('.self::metadataVector(config: $config).')';
	}//end metadataIndexSql()

	/**
	 * The query side of the match, with the term already quoted by the caller.
	 *
	 * @param string $config     The configuration name.
	 * @param string $quotedTerm The term as an SQL literal or a bound parameter placeholder.
	 *
	 * @return string The SQL expression.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function query(string $config, string $quotedTerm): string {
		return "plainto_tsquery('".$config."', ".$quotedTerm.")";
	}//end query()
}//end class
