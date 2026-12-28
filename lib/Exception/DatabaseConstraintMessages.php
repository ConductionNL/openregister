<?php

/**
 * OpenRegister DatabaseConstraintMessages
 *
 * The user sentence for each recognised database error shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * Maps a raw database error message to the sentence a user reads.
 *
 * Rules are tried in order and the first whose needles occur wins, so the
 * order of each table is part of the mapping. `{type}` stands for the entity
 * type being saved.
 */
final class DatabaseConstraintMessages {

	/**
	 * The rule tables, read once from database-constraint-messages.json. Each has
	 * `rules` (needles and the sentence) and the `fallback` sentence of an error no
	 * rule recognises.
	 *
	 * `duplicate` holds the rules for a duplicate-entry error (MySQL/MariaDB
	 * "Duplicate entry ... for key ...", PostgreSQL "duplicate key value violates
	 * unique constraint ..."). BOTH index names are matched, old and new:
	 * Version1Date20260723000000 renamed `schemas_organisation_slug_unique` to
	 * `schemas_org_app_slug_unique` (and the register equivalent) when it widened
	 * the key to (organisation, application, slug). The old names stay so an
	 * instance that has not yet migrated keeps its message too.
	 *
	 * `general` holds the rules for every other error: foreign key, NOT NULL,
	 * CHECK, length, SQLSTATE.
	 *
	 * @var array<string, array{rules: list<array{0: list<string>, 1: string}>, fallback: string}>|null
	 */
	private static ?array $tables = null;

	/**
	 * The user sentence for one database error message.
	 *
	 * @param string $dbMessage The database error message.
	 * @param string $entityType The type of entity being saved.
	 *
	 * @return string The sentence.
	 *
	 * @spec openspec/specs/silent-field-loss/spec.md#requirement-the-slug-collision-message-survives-the-index-rename-req-sl-002
	 */
	public static function forMessage(string $dbMessage, string $entityType): string {
		$template = self::template(dbMessage: $dbMessage, table: self::table(name: 'general'));
		if (self::isDuplicate(dbMessage: $dbMessage) === true) {
			$template = self::template(dbMessage: $dbMessage, table: self::table(name: 'duplicate'));
		}

		return str_replace('{type}', $entityType, $template);
	}//end forMessage()

	/**
	 * Whether the message is a duplicate-entry error, in MySQL/MariaDB's or PostgreSQL's wording.
	 *
	 * @param string $dbMessage The database error message.
	 *
	 * @return bool True for a duplicate entry.
	 */
	private static function isDuplicate(string $dbMessage): bool {
		if (str_contains($dbMessage, 'Duplicate entry') === true && str_contains($dbMessage, 'for key') === true) {
			return true;
		}

		return str_contains($dbMessage, 'duplicate key value violates unique constraint');
	}//end isDuplicate()

	/**
	 * The sentence of the first rule with a needle in the message.
	 *
	 * @param string $dbMessage The database error message.
	 * @param array{rules: list<array{0: list<string>, 1: string}>, fallback: string} $table The rules, in order, and the fallback.
	 *
	 * @return string The sentence template.
	 */
	private static function template(string $dbMessage, array $table): string {
		foreach ($table['rules'] as $rule) {
			foreach ($rule[0] as $needle) {
				if (str_contains($dbMessage, $needle) === true) {
					return $rule[1];
				}
			}
		}

		return $table['fallback'];
	}//end template()

	/**
	 * One of the tables read from database-constraint-messages.json.
	 *
	 * @param string $name The table: duplicate or general.
	 *
	 * @return array{rules: list<array{0: list<string>, 1: string}>, fallback: string} The table.
	 *
	 * @spec exclude reader of tables moved out of this class into JSON, no capability of its own
	 */
	private static function table(string $name): array {
		if (self::$tables === null) {
			$json = (string) file_get_contents(__DIR__.'/database-constraint-messages.json');
			self::$tables = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
		}

		return self::$tables[$name];
	}//end table()
}//end class
