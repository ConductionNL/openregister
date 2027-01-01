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
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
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
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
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
	 * @param PartyRelationshipSources $sources The schemas declaring relationship grants, the relationship records
	 *                                          naming a party, and who acts for a party.
	 * @param ITimeFactory             $clock   Today, for the period.
	 * @param LoggerInterface          $logger  Says why a lookup answered "no".
	 */
	public function __construct(
		private readonly PartyRelationshipSources $sources,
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
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function grantFor(?string $userId, ObjectEntity $object, string $verb): ?array {
		return $this->grantOn(ask: new RelationshipGrantAsk(userId: $userId, objectUuid: $object->getUuid(), verb: $verb));
	}//end grantFor()

	/**
	 * The relationship that grants the asked verb to the caller on the record now, or null.
	 *
	 * @param RelationshipGrantAsk $ask The caller, the record and the verb.
	 *
	 * @return array<string, mixed>|null The relationship as the scopes read names it.
	 */
	private function grantOn(RelationshipGrantAsk $ask): ?array {
		if ($ask->isAskable() === false) {
			return null;
		}

		try {
			return $this->firstGrant(ask: $ask);
		} catch (Throwable $e) {
			// Fail CLOSED: a relationship that cannot be read grants nothing.
			$this->logger->warning(
				message: '[PartyRelationshipGrantResolver] Could not read the party relationships; no relationship grants access',
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $ask->objectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end grantOn()

	/**
	 * Whether any schema declares relationship grants, so a relationship can grant anything at all.
	 *
	 * Fail closed: schemas that cannot be read count as no declaration.
	 *
	 * @return bool True when at least one well-formed declaration exists.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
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
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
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
	 * @param RelationshipGrantAsk $ask An askable ask: the caller, the record and the verb.
	 *
	 * @return array<string, mixed>|null The relationship's provenance.
	 */
	private function firstGrant(RelationshipGrantAsk $ask): ?array {
		$declared = $this->declaredGranting(verb: $ask->verb);
		if ($declared === []) {
			return null;
		}

		foreach ($this->partiesOfRecord(objectUuid: (string)$ask->objectUuid, declared: $declared) as $candidate) {
			$grant = $this->grantThroughParty(ask: $ask, candidate: $candidate);
			if ($grant !== null) {
				return $grant;
			}
		}

		return null;
	}//end firstGrant()

	/**
	 * The declared schemas whose relationship types grant the verb.
	 *
	 * @param string $verb The verb asked for.
	 *
	 * @return array The declared schema entries that grant it.
	 */
	private function declaredGranting(string $verb): array {
		return array_filter(
			$this->declaredSchemas(),
			static fn (array $entry): bool => $entry['declaration']->typesGranting(verb: $verb) !== []
		);
	}//end declaredGranting()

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
			$parties = $this->sources->relationships->partiesOfRecord(objectUuid: $objectUuid, roles: $entry['declaration']->recordRoles, today: $today);
			foreach ($parties as $party) {
				yield [$party, $entry];
			}
		}
	}//end partiesOfRecord()

	/**
	 * The relationship to one party that admits the caller, or null.
	 *
	 * @param RelationshipGrantAsk                                                                  $ask       The caller and the verb.
	 * @param array{0: string, 1: array{schema: Schema, declaration: RelationshipGrantDeclaration}} $candidate The party whose
	 *                                                                                                         record it is, and the relationship schema.
	 *
	 * @return array<string, mixed>|null The relationship's provenance.
	 */
	private function grantThroughParty(RelationshipGrantAsk $ask, array $candidate): ?array {
		$entry       = $candidate[1];
		$declaration = $entry['declaration'];
		foreach ($this->currentRelationships(verb: $ask->verb, candidate: $candidate) as $relationship) {
			$actingAs = array_values(
				array_intersect($declaration->actsAs, $this->sources->roles->rolesHeldBy(userId: (string)$ask->userId, objectUuid: $relationship->from))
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
	 * @param string                                                                                $verb      The verb.
	 * @param array{0: string, 1: array{schema: Schema, declaration: RelationshipGrantDeclaration}} $candidate The party whose
	 *                                                                                                         record it is, and the relationship schema.
	 *
	 * @return array<int, PartyRelationship> The current granting relationships, in record order.
	 */
	private function currentRelationships(string $verb, array $candidate): array {
		[$party, $entry] = $candidate;
		$declaration = $entry['declaration'];
		$grant       = [$party, $declaration->typesGranting(verb: $verb)];
		$now         = $this->clock->getDateTime();
		$current     = [];
		foreach ($this->recordsNamingParty(party: $party, entry: $entry) as $uuid => $data) {
			$relationship = PartyRelationship::fromData(record: ['uuid' => (string)$uuid, 'data' => $data], declaration: $declaration);
			if ($this->isCurrentGrant(relationship: $relationship, grant: $grant, now: $now) === true) {
				$current[] = $relationship;
			}
		}

		return $current;
	}//end currentRelationships()

	/**
	 * The relationship records of a schema that name the party.
	 *
	 * @param string               $party The party's uuid.
	 * @param array<string, mixed> $entry The declared schema and its declaration.
	 *
	 * @return array<string, array<string, mixed>> The records by uuid.
	 */
	private function recordsNamingParty(string $party, array $entry): array {
		return $this->sources->relationships->recordsNaming(
			schemaId: (int)$entry['schema']->getId(),
			property: $entry['declaration']->fields['to'],
			partyUuid: $party
		);
	}//end recordsNamingParty()

	/**
	 * Whether a relationship grants to the party and is current on the given day.
	 *
	 * @param PartyRelationship|null                  $relationship The relationship, null when the record is malformed.
	 * @param array{0: string, 1: array<int, string>} $grant        The party and the relationship types granting the verb.
	 * @param DateTimeInterface                       $now          The day to check.
	 *
	 * @return bool True when it grants and is current.
	 */
	private function isCurrentGrant(?PartyRelationship $relationship, array $grant, DateTimeInterface $now): bool {
		return self::isGrantingTo(relationship: $relationship, grant: $grant) === true && $relationship->isCurrentOn(now: $now) === true;
	}//end isCurrentGrant()

	/**
	 * Whether a relationship record reads, names the party at its `to` end and is of a granting type.
	 *
	 * @param PartyRelationship|null                    $relationship The relationship, null when the record is malformed.
	 * @param array{0: string, 1: array<int, string>} $grant        The party whose record it is, and the relationship types granting the verb.
	 *
	 * @return bool True when the relationship grants to the party, whatever its period.
	 *
	 * @phpstan-assert-if-true PartyRelationship $relationship
	 */
	private static function isGrantingTo(?PartyRelationship $relationship, array $grant): bool {
		[$party, $types] = $grant;
		return $relationship !== null && $relationship->to === $party && in_array($relationship->type, $types, true) === true;
	}//end isGrantingTo()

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
		foreach ($this->sources->schemas->findAllWithConfigurationKey(key: RelationshipGrantDeclaration::ANNOTATION, _multitenancy: false) as $schema) {
			$declaration = RelationshipGrantDeclaration::fromSchema(schema: $schema);
			if ($declaration !== null) {
				$declared[] = ['schema' => $schema, 'declaration' => $declaration];
			}
		}

		$this->declared = $declared;
		return $declared;
	}//end declaredSchemas()
}//end class
