<?php

/**
 * The verbs a party relationship type grants on the other party's records.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;

/**
 * The `x-openregister-relationship-grants` declaration of one relationship schema.
 *
 * The declaration lives in the configuration of the schema whose records ARE
 * party relationships (pipelinq's `relationship`, or any schema of the same
 * shape):
 *
 *   "x-openregister-relationship-grants": {
 *     "types": {"gemachtigde": ["read"], "guardian": ["read", "update"]},
 *     "actsAs": ["self"],
 *     "recordRoles": ["aanvrager"],
 *     "fields": {"from": "fromContact", "to": "toContact", "type": "type",
 *                "start": "startDate", "end": "endDate"}
 *   }
 *
 * DIRECTION. A relationship record's `from` end is the party that receives the
 * access, its `to` end the party whose records it reaches: "A is gemachtigde
 * of B" is stored with A in `from` and B in `to`.
 *
 * WHO IS THE PARTY AT THE GRANTING END. A party is a record, not an account,
 * and openregister keeps no identity column between the two. So the
 * declaration names the party roles (`actsAs`) through which a Nextcloud user
 * acts for a party: a user link on the party's own record in one of those
 * roles, inside its period. That is the same link row a grant to a slot reads
 * (REQ-GSR-001), read the same way, so no second identity model is invented.
 * `actsAs` is required: an implicit mapping would hand the access to whoever
 * happens to be linked to a party for some other reason.
 *
 * WHICH RECORDS ARE THE OTHER PARTY'S. A record is the party's when the party
 * holds a current party link on it in one of the `recordRoles`; absent, only
 * the party the record is filed against (the primary party) counts.
 *
 * `fields` names where the relationship record keeps its two ends, its type
 * and its period. Each defaults to the property pipelinq's `relationship`
 * schema uses, so that schema needs no `fields` at all.
 *
 * FAIL CLOSED. A schema without the key grants nothing; a malformed block
 * grants nothing either ({@see fromSchema()} answers null) and is refused at
 * save with {@see errorsOf()}. `manage` can never be granted: a relationship
 * is not a route to administration.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class RelationshipGrantDeclaration {

	/**
	 * The schema configuration key.
	 *
	 * @var string
	 */
	public const ANNOTATION = Schema::RELATIONSHIP_GRANTS_ANNOTATION;

	/**
	 * Verbs a relationship may never grant.
	 *
	 * @var array<int, string>
	 */
	public const REFUSED_VERBS = ['manage'];

	/**
	 * Where the relationship record keeps its ends, type and period, by default.
	 *
	 * @var array<string, string>
	 */
	public const DEFAULT_FIELDS = [
		'from' => 'fromContact',
		'to' => 'toContact',
		'type' => 'type',
		'start' => 'startDate',
		'end' => 'endDate',
	];

	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, string>> $types       Relationship type => the verbs it grants.
	 * @param array<int, string>                $actsAs      The roles on a party's record through which a user acts for it.
	 * @param array<int, string>                $recordRoles The roles that make a record the party's; empty means the primary party only.
	 * @param array<string, string>             $fields      Where the record keeps from, to, type, start and end.
	 */
	public function __construct(
		public readonly array $types,
		public readonly array $actsAs,
		public readonly array $recordRoles = [],
		public readonly array $fields = self::DEFAULT_FIELDS,
	) {
	}//end __construct()

	/**
	 * The schema's declaration, or null when it declares none or a malformed one.
	 *
	 * @param Schema|null $schema The relationship schema.
	 *
	 * @return self|null The declaration.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public static function fromSchema(?Schema $schema): ?self {
		if ($schema === null) {
			return null;
		}

		return self::fromBlock(block: (($schema->getConfiguration() ?? [])[self::ANNOTATION] ?? null));
	}//end fromSchema()

	/**
	 * A declaration from its block, or null when the block is absent or malformed.
	 *
	 * @param mixed $block The configured block.
	 *
	 * @return self|null The declaration.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public static function fromBlock(mixed $block): ?self {
		if ($block === null || self::errorsOf(block: $block) !== []) {
			return null;
		}

		return new self(
			types: self::typesOf(types: $block['types']),
			actsAs: self::names(value: $block['actsAs']),
			recordRoles: self::names(value: ($block['recordRoles'] ?? [])),
			fields: self::fieldsOf(fields: ($block['fields'] ?? []))
		);
	}//end fromBlock()

	/**
	 * The type map of a sound block: each trimmed type with its trimmed, distinct verbs.
	 *
	 * @param array<int|string, mixed> $types The `types` value.
	 *
	 * @return array<string, array<int, string>> Relationship type => the verbs it grants.
	 */
	private static function typesOf(array $types): array {
		$read = [];
		foreach ($types as $type => $verbs) {
			$read[trim((string)$type)] = self::names(value: $verbs);
		}

		return $read;
	}//end typesOf()

	/**
	 * The field map of a sound block: the defaults with each declared property, trimmed.
	 *
	 * @param array<string, string> $fields The `fields` value.
	 *
	 * @return array<string, string> Where the record keeps from, to, type, start and end.
	 */
	private static function fieldsOf(array $fields): array {
		$read = self::DEFAULT_FIELDS;
		foreach ($fields as $end => $property) {
			$read[$end] = trim($property);
		}

		return $read;
	}//end fieldsOf()

	/**
	 * Every reason the block cannot be honoured; empty when it can.
	 *
	 * @param mixed $block The configured block.
	 *
	 * @return array<int, string> The faults, in a stable order.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public static function errorsOf(mixed $block): array {
		if (is_array($block) === false || array_is_list($block) === true) {
			return ['the declaration must be an object'];
		}

		return array_merge(
			self::typeErrors(value: ($block['types'] ?? null)),
			self::roleErrors(block: $block),
			self::fieldErrors(value: ($block['fields'] ?? []))
		);
	}//end errorsOf()

	/**
	 * The faults of the party roles: `actsAs` and, when given, `recordRoles`.
	 *
	 * @param array<string, mixed> $block The configured block.
	 *
	 * @return array<int, string> The faults.
	 */
	private static function roleErrors(array $block): array {
		$errors = [];
		if (self::isNonEmptyNameList(value: ($block['actsAs'] ?? null)) === false) {
			$errors[] = '`actsAs` must be a non-empty list of the party roles through which a user acts for a party';
		}

		if (array_key_exists('recordRoles', $block) === true && self::isNameList(value: $block['recordRoles']) === false) {
			$errors[] = '`recordRoles` must be a list of party roles';
		}

		return $errors;
	}//end roleErrors()

	/**
	 * The verbs one relationship type grants; none for an undeclared type.
	 *
	 * @param string $type The relationship record's type.
	 *
	 * @return array<int, string> The verbs.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function verbsFor(string $type): array {
		return ($this->types[trim($type)] ?? []);
	}//end verbsFor()

	/**
	 * The relationship types that grant this verb.
	 *
	 * @param string $verb The verb asked for.
	 *
	 * @return array<int, string> The types, in declared order.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function typesGranting(string $verb): array {
		$types = [];
		foreach ($this->types as $type => $verbs) {
			if (in_array($verb, $verbs, true) === true) {
				$types[] = (string)$type;
			}
		}

		return $types;
	}//end typesGranting()

	/**
	 * The faults of the type map.
	 *
	 * @param mixed $value The `types` value.
	 *
	 * @return array<int, string> The faults.
	 */
	private static function typeErrors(mixed $value): array {
		if (self::isNonEmptyMap(value: $value) === false) {
			return ['`types` must map each relationship type to the verbs it grants'];
		}

		$errors = [];
		foreach ($value as $type => $verbs) {
			$errors = array_merge($errors, self::typeEntryErrors(type: (string)$type, verbs: $verbs));
		}

		return $errors;
	}//end typeErrors()

	/**
	 * The faults of one relationship type and its verbs.
	 *
	 * @param string $type  The relationship type.
	 * @param mixed  $verbs The verbs it grants.
	 *
	 * @return array<int, string> The faults.
	 */
	private static function typeEntryErrors(string $type, mixed $verbs): array {
		if (trim($type) === '' || self::isNonEmptyNameList(value: $verbs) === false) {
			return ['`types.' . $type . '` must be a non-empty list of verbs'];
		}

		$refused = array_values(array_intersect(self::names(value: $verbs), self::REFUSED_VERBS));
		if ($refused === []) {
			return [];
		}

		return ['`types.' . $type . '` may not include ' . implode(', ', $refused) . ': a relationship is not a route to administration'];
	}//end typeEntryErrors()

	/**
	 * The faults of the field map.
	 *
	 * @param mixed $value The `fields` value.
	 *
	 * @return array<int, string> The faults.
	 */
	private static function fieldErrors(mixed $value): array {
		if ($value !== [] && self::isNonEmptyMap(value: $value) === false) {
			return ['`fields` must map from, to, type, start and end to property names'];
		}

		$errors = [];
		foreach ($value as $end => $property) {
			$errors = array_merge($errors, self::fieldEntryErrors(end: (string)$end, property: $property));
		}

		return $errors;
	}//end fieldErrors()

	/**
	 * The faults of one field: it must be a known end naming a property.
	 *
	 * @param string $end      The end: from, to, type, start or end.
	 * @param mixed  $property The property it is kept in.
	 *
	 * @return array<int, string> The faults.
	 */
	private static function fieldEntryErrors(string $end, mixed $property): array {
		if (array_key_exists($end, self::DEFAULT_FIELDS) === false) {
			return ['`fields.' . $end . '` is not one of from, to, type, start, end'];
		}

		if (self::isName(value: $property) === false) {
			return ['`fields.' . $end . '` must name a property'];
		}

		return [];
	}//end fieldEntryErrors()

	/**
	 * Whether the value is a non-empty map (an array that is not a list).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty map.
	 */
	private static function isNonEmptyMap(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === false;
	}//end isNonEmptyMap()

	/**
	 * Whether the value is a non-empty list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty name list.
	 */
	private static function isNonEmptyNameList(mixed $value): bool {
		return $value !== [] && self::isNameList(value: $value) === true;
	}//end isNonEmptyNameList()

	/**
	 * Whether the value is a list of non-blank strings.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a list whose every item is a non-blank string.
	 */
	private static function isNameList(mixed $value): bool {
		if (is_array($value) === false || array_is_list($value) === false) {
			return false;
		}

		foreach ($value as $item) {
			if (self::isName(value: $item) === false) {
				return false;
			}
		}

		return true;
	}//end isNameList()

	/**
	 * Whether the value is a non-blank string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-blank string.
	 */
	private static function isName(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isName()

	/**
	 * The trimmed, distinct names of a list.
	 *
	 * @param mixed $value The list.
	 *
	 * @return array<int, string> The names.
	 */
	private static function names(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$names = [];
		foreach ($value as $item) {
			if (self::isName(value: $item) === true) {
				$names[] = trim($item);
			}
		}

		return array_values(array_unique($names));
	}//end names()
}//end class
