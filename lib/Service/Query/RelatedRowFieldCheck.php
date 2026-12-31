<?php

/**
 * The fields of a related schema that a related-row filter may match on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;

/**
 * Refuses every field a related-row filter names that the caller may not read,
 * or that is shown only through the logged reveal. Split from RelatedRowAccess,
 * which adds the row and organisation terms.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
 */
final class RelatedRowFieldCheck
{

	/**
	 * Constructor.
	 *
	 * @param PropertyReadGuard $guard Decides whether the caller may read a property.
	 */
	public function __construct(private readonly PropertyReadGuard $guard) {
	}//end __construct()

	/**
	 * Refuse a block that names a field that is not a readable property of the related schema.
	 *
	 * 🔴 TWO REFUSALS, ONE MESSAGE. A field must be a PROPERTY of the related
	 * schema, not merely a well-formed name: a magic table also has metadata
	 * columns (`_owner`, `_organisation`, `_authorization`, `_status`), and a
	 * `gt`/`lt` on those discloses object-level sharing metadata of readable rows
	 * by binary search, while an unknown name reached the database as an unknown
	 * column (HTTP 500 instead of the 400 the parser answers elsewhere).
	 *
	 * 🔴 A CONDITION IS A BOOLEAN ORACLE ON THE FIELD IT NAMES. The related
	 * schema's ROW predicate decides which rows may be consulted; it says
	 * nothing about which of their fields. Without this a caller who cannot read
	 * `salary` can still binary-search it with `gt`/`lt`. The refusal is worded
	 * like an unknown property on purpose, so a refused field cannot be told
	 * apart from one that does not exist.
	 *
	 * Covers every property of the related schema the SQL reads: each condition
	 * field and, for `_related`, the foreign key the join compares (for
	 * `_referenced` the foreign key is a property of the outer schema, which this
	 * class is not given).
	 *
	 * @param RelatedRowFilter $filter The parsed block.
	 * @param Schema           $schema The related schema.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a named field is not a property of the schema, or is withheld from the caller.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-a-property-read-rule-holds-on-every-route-that-returns-its-value
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	public function assertReadable(RelatedRowFilter $filter, Schema $schema): void {
		$properties = $schema->getProperties();
		$explicit = ExplicitRevealRules::explicitProperties(schema: $schema);
		foreach (self::fieldsRead(filter: $filter) as $field) {
			self::assertNotRevealOnly(field: $field, explicit: $explicit);
			if (array_key_exists($field, $properties) === false
				|| $this->guard->mayRead(schema: $schema, property: $field) === false
			) {
				throw new InvalidArgumentException(
					sprintf('\'%s\' is not a property of schema \'%s\' that a related-row filter can match on.', $field, $filter->schema)
				);
			}
		}
	}//end assertReadable()

	/**
	 * The related schema's properties the filter's SQL reads: each condition field, then the `_related` foreign key.
	 *
	 * @param RelatedRowFilter $filter The parsed block.
	 *
	 * @return array<int, string> The property names, in that order.
	 */
	private static function fieldsRead(RelatedRowFilter $filter): array {
		$fields = array_column($filter->conditions, 'field');
		if ($filter->direction !== RelatedRowFilter::DIRECTION_FORWARD) {
			$fields[] = $filter->foreignKey;
		}

		return array_map('strval', $fields);
	}//end fieldsRead()

	/**
	 * Refuse a field whose value is shown only through the logged reveal.
	 *
	 * A value shown only through the logged reveal cannot be matched on
	 * through a related row either: that would read it without the reveal.
	 *
	 * @param string             $field    The property the filter reads.
	 * @param array<int, string> $explicit The schema's reveal-only properties.
	 *
	 * @return void
	 *
	 * @throws ExplicitRevealQueryException When the field is reveal-only.
	 */
	private static function assertNotRevealOnly(string $field, array $explicit): void {
		if (in_array($field, $explicit, true) === true) {
			throw new ExplicitRevealQueryException(
				message: sprintf('\'%s\' is shown only on request, so a related-row filter cannot match on it.', $field)
			);
		}
	}//end assertNotRevealOnly()
}//end class
