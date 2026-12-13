<?php

/**
 * A grant from a relationship: dated access to the other party's records.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether a current party relationship carries a verb to the caller on one record.
 *
 * The chain, read at evaluation and never copied onto the record (design D-2):
 *
 *   1. the record is party B's: B holds a current party link on it, as the
 *      primary party or in one of the declaration's `recordRoles`;
 *   2. a relationship record names B at its `to` end, its type is declared to
 *      grant the verb, and its period covers today;
 *   3. the caller acts for the party A at its `from` end: a user link on A's
 *      own record in one of the declaration's `actsAs` roles, inside its
 *      period, read through {@see PartyRoleSlotResolver}, the same reader a
 *      grant to a slot uses.
 *
 * When the relationship ends, the access ends with nothing to clean up, and a
 * relationship granting access to forty records writes nothing on any of them.
 *
 * FAIL CLOSED, EVERYWHERE. No caller, no declaring schema, no party on the
 * record, a malformed relationship, an unreadable period, an unreadable link
 * table or search: each answers "no relationship grants this", which hides
 * access rather than handing it out.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
class PartyRelationshipGrantResolver {

	/**
	 * The relationship schemas and their declarations, read once per instance.
	 *
	 * @var array<int, array{schema: Schema, declaration: RelationshipGrantDeclaration}>|null
	 */
	private ?array $declared = null;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface             $schemas       Finds the schemas declaring relationship grants.
	 * @param PartyRelationshipRecordsInterface $relationships The relationship records naming a party, and the parties of a record.
	 * @param PartyRoleSlotResolver             $roles         Who acts for a party: the roles a user holds on its record.
	 * @param ITimeFactory                      $clock         Today, for the period.
	 * @param LoggerInterface                   $logger        Says why a lookup answered "no".
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly PartyRelationshipRecordsInterface $relationships,
		private readonly PartyRoleSlotResolver $roles,
		private readonly ITimeFactory $clock,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The relationship that grants this verb to the caller on the record now, or null.
	 *
	 * @param string|null  $userId The caller.
	 * @param ObjectEntity $object The record.
	 * @param string       $verb   The verb asked for.
	 *
	 * @return array<string, mixed>|null The relationship as the scopes read names it.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function grantFor(?string $userId, ObjectEntity $object, string $verb): ?array {
		$objectUuid = $object->getUuid();
		if (self::isAskable(userId: $userId, objectUuid: $objectUuid, verb: $verb) === false) {
			return null;
		}

		try {
			return $this->firstGrant(userId: $userId, objectUuid: $objectUuid, verb: $verb);
		} catch (Throwable $e) {
			// Fail CLOSED: a relationship that cannot be read grants nothing.
			$this->logger->warning(
				message: '[PartyRelationshipGrantResolver] Could not read the party relationships; no relationship grants access',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end grantFor()

	/**
	 * Whether any schema declares relationship grants, so a relationship can grant anything at all.
	 *
	 * Fail closed: schemas that cannot be read count as no declaration.
	 *
	 * @return bool True when at least one well-formed declaration exists.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function declaresAny(): bool {
		try {
			return $this->declaredSchemas() !== [];
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[PartyRelationshipGrantResolver] Could not read the relationship declarations; no relationship grants access',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end declaresAny()

	/**
	 * The relationships granting each verb, keyed by the verbs some relationship grants.
	 *
	 * @param string|null        $userId  The caller.
	 * @param ObjectEntity       $object  The record.
	 * @param array<int, string> $actions The verbs.
	 *
	 * @return array<string, array<string, mixed>> Verb => the relationship granting it.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function grantsFor(?string $userId, ObjectEntity $object, array $actions): array {
		$grants = [];
		foreach ($actions as $action) {
			$grant = $this->grantFor(userId: $userId, object: $object, verb: $action);
			if ($grant !== null) {
				$grants[$action] = $grant;
			}
		}

		return $grants;
	}//end grantsFor()

	/**
	 * The first relationship admitting the caller, walking the chain in the class docblock.
	 *
	 * @param string $userId     The caller.
	 * @param string $objectUuid The record.
	 * @param string $verb       The verb.
	 *
	 * @return array<string, mixed>|null The relationship's provenance.
	 */
	private function firstGrant(string $userId, string $objectUuid, string $verb): ?array {
		$declared = array_filter(
			$this->declaredSchemas(),
			static fn (array $entry): bool => $entry['declaration']->typesGranting(verb: $verb) !== []
		);
		if ($declared === []) {
			return null;
		}

		foreach ($this->partiesOfRecord(objectUuid: $objectUuid, declared: $declared) as [$party, $entry]) {
			$grant = $this->grantThroughParty(userId: $userId, party: $party, verb: $verb, entry: $entry);
			if ($grant !== null) {
				return $grant;
			}
		}

		return null;
	}//end firstGrant()

	/**
	 * The record's parties under each declaring schema, in declaration order, read as they are asked for.
	 *
	 * @param string                                                                      $objectUuid The record.
	 * @param array<int, array{schema: Schema, declaration: RelationshipGrantDeclaration}> $declared   The declaring schemas.
	 *
	 * @return \Generator<int, array{0: string, 1: array{schema: Schema, declaration: RelationshipGrantDeclaration}}> Party and schema pairs.
	 */
	private function partiesOfRecord(string $objectUuid, array $declared): \Generator {
		$today = $this->clock->getDateTime();
		foreach ($declared as $entry) {
			$parties = $this->relationships->partiesOfRecord(objectUuid: $objectUuid, roles: $entry['declaration']->recordRoles, today: $today);
			foreach ($parties as $party) {
				yield [$party, $entry];
			}
		}
	}//end partiesOfRecord()

	/**
	 * The relationship to one party that admits the caller, or null.
	 *
	 * @param string                                                             $userId The caller.
	 * @param string                                                             $party  The party whose record it is.
	 * @param string                                                             $verb   The verb.
	 * @param array{schema: Schema, declaration: RelationshipGrantDeclaration} $entry  The relationship schema.
	 *
	 * @return array<string, mixed>|null The relationship's provenance.
	 */
	private function grantThroughParty(string $userId, string $party, string $verb, array $entry): ?array {
		$declaration = $entry['declaration'];
		foreach ($this->currentRelationships(party: $party, verb: $verb, entry: $entry) as $relationship) {
			$actingAs = array_values(
				array_intersect($declaration->actsAs, $this->roles->rolesHeldBy(userId: $userId, objectUuid: $relationship->from))
			);
			if ($actingAs !== []) {
				return $relationship->provenance(schemaId: (string)$entry['schema']->getId()) + ['actsAs' => $actingAs[0]];
			}
		}

		return null;
	}//end grantThroughParty()

	/**
	 * The relationships to one party that are of a type granting the verb and cover today.
	 *
	 * @param string                                                             $party The party whose record it is.
	 * @param string                                                             $verb  The verb.
	 * @param array{schema: Schema, declaration: RelationshipGrantDeclaration} $entry The relationship schema.
	 *
	 * @return array<int, PartyRelationship> The current granting relationships, in record order.
	 */
	private function currentRelationships(string $party, string $verb, array $entry): array {
		$declaration = $entry['declaration'];
		$types = $declaration->typesGranting(verb: $verb);
		$now = $this->clock->getDateTime();
		$records = $this->relationships->recordsNaming(schemaId: (int)$entry['schema']->getId(), property: $declaration->fields['to'], partyUuid: $party);
		$current = [];
		foreach ($records as $uuid => $data) {
			$relationship = PartyRelationship::fromData(uuid: (string)$uuid, data: $data, declaration: $declaration);
			if (self::isGrantingTo(relationship: $relationship, party: $party, types: $types) === true
				&& $relationship->isCurrentOn(now: $now) === true
			) {
				$current[] = $relationship;
			}
		}

		return $current;
	}//end currentRelationships()

	/**
	 * Whether a relationship record reads, names the party at its `to` end and is of a granting type.
	 *
	 * @param PartyRelationship|null $relationship The relationship, null when the record is malformed.
	 * @param string                 $party        The party whose record it is.
	 * @param array<int, string>     $types        The relationship types granting the verb.
	 *
	 * @return bool True when the relationship grants to the party, whatever its period.
	 *
	 * @phpstan-assert-if-true PartyRelationship $relationship
	 */
	private static function isGrantingTo(?PartyRelationship $relationship, string $party, array $types): bool {
		return $relationship !== null && $relationship->to === $party && in_array($relationship->type, $types, true) === true;
	}//end isGrantingTo()

	/**
	 * Whether the ask names a caller, a record and a verb a relationship may grant at all.
	 *
	 * @param string|null $userId     The caller.
	 * @param string|null $objectUuid The record.
	 * @param string      $verb       The verb asked for.
	 *
	 * @return bool True when a relationship could answer the ask.
	 */
	private static function isAskable(?string $userId, ?string $objectUuid, string $verb): bool {
		return in_array($userId, [null, ''], true) === false
			&& in_array($objectUuid, [null, ''], true) === false
			&& in_array($verb, RelationshipGrantDeclaration::REFUSED_VERBS, true) === false;
	}//end isAskable()

	/**
	 * The schemas declaring relationship grants, with a well-formed declaration.
	 *
	 * @return array<int, array{schema: Schema, declaration: RelationshipGrantDeclaration}> The declaring schemas.
	 */
	private function declaredSchemas(): array {
		if ($this->declared !== null) {
			return $this->declared;
		}

		$declared = [];
		foreach ($this->schemas->findAllWithConfigurationKey(key: RelationshipGrantDeclaration::ANNOTATION, _multitenancy: false) as $schema) {
			$declaration = RelationshipGrantDeclaration::fromSchema(schema: $schema);
			if ($declaration !== null) {
				$declared[] = ['schema' => $schema, 'declaration' => $declaration];
			}
		}

		$this->declared = $declared;
		return $declared;
	}//end declaredSchemas()
}//end class
