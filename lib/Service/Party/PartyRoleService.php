<?php

/**
 * A party on an object, in a role, for a period.
 *
 * A property that points at a person answers one question: who is the
 * requester. Every other question needs a second property, and a case with
 * two gemachtigden needs a third. So the party is a row: object, party,
 * role, period. More than one party holds a role, one party holds several
 * roles, and which party the object is filed against is a flag on one of
 * those rows rather than a convention per app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PersonLinkEventsInterface;
use OCP\AppFramework\Db\Entity;
use Throwable;

/**
 * The write and read surface for the parties on an object.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The party role reuses the
 *   link rows, the party records, the schema vocabulary, the audit trail and
 *   the person-link events rather than growing a second copy of any of them.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One class owns the whole
 *   party-on-an-object contract: list, add, remove, replace the primary party,
 *   and the accepted-kind refusal that every one of those must clear. Splitting
 *   it would scatter a single refusal rule across four services, which is
 *   exactly how an unchecked write path appears.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
class PartyRoleService implements PartyRoleServiceInterface {

	/**
	 * The audit action written when the party a case is filed against changes.
	 */
	public const PRIMARY_REPLACED_ACTION = 'party.primary-replaced';

	/**
	 * Constructor.
	 *
	 * @param PartyRoleRecords $records The link rows, the link writer and the audit trail.
	 * @param TrustedPartyReaderInterface $parties The party records.
	 * @param SchemaMapperInterface $schemas The schemas, for the accepted kinds and roles.
	 * @param PersonLinkEventsInterface $events Announces what happened to a link.
	 */
	public function __construct(
		private readonly PartyRoleRecords $records,
		private readonly TrustedPartyReaderInterface $parties,
		private readonly SchemaMapperInterface $schemas,
		private readonly PersonLinkEventsInterface $events,
	) {
	}//end __construct()

	/**
	 * The parties on an object, grouped by role, with what the schema accepts.
	 *
	 * @param string $objectUuid The object uuid.
	 * @param int|string|null $schemaId The object's schema, for the vocabulary.
	 *
	 * @return array<string, mixed> The listing: `results`, `total`, `byRole`, the
	 *         schema's `kinds` and `roles`, and the `primary` party's uuid.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function listForObject(string $objectUuid, int|string|null $schemaId): array {
		$listing = $this->linkListing(objectUuid: $objectUuid);
		$configuration = $this->schemaOf(schemaId: $schemaId)?->getConfiguration();
		$vocabulary = new VocabularyEntries();

		return [
			'results' => $listing['results'],
			'total' => count($listing['results']),
			'byRole' => $listing['byRole'],
			'kinds' => $vocabulary->configuredVocabulary(configuration: $configuration, config: 'partyKinds'),
			'roles' => $vocabulary->configuredVocabulary(configuration: $configuration, config: 'linkRoles'),
			'primary' => $listing['primary'],
		];
	}//end listForObject()

	/**
	 * An object's party links as rows, grouped by role, with the primary party's uuid.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array{results: list<array<string, mixed>>, byRole: array<string, list<array<string, mixed>>>, primary: ?string}
	 */
	private function linkListing(string $objectUuid): array {
		$listing = ['results' => [], 'byRole' => [], 'primary' => null];
		foreach ($this->records->links->findPartiesForObject(objectUuid: $objectUuid) as $link) {
			$row = $link->jsonSerialize();
			$listing['results'][] = $row;
			$listing['byRole'][$this->roleOf(link: $link)][] = $row;
			if ($link->getPrimaryParty() === true) {
				$listing['primary'] = $link->getPartyUuid();
			}
		}

		return $listing;
	}//end linkListing()

	/**
	 * A link's role, `other` when it has none.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The party link.
	 *
	 * @return string
	 */
	private function roleOf(PartyLinkRecordInterface&Entity $link): string {
		$role = (string)($link->getRole() ?? '');
		if ($role === '') {
			return 'other';
		}

		return $role;
	}//end roleOf()

	/**
	 * Give a party a role on an object.
	 *
	 * @param string $objectUuid The object uuid.
	 * @param int $registerId The register id.
	 * @param int|string|null $schemaId The object's schema id.
	 * @param array<string, mixed> $payload `partyUuid`, `role`, `validFrom`, `validUntil`, `note`, `primary`.
	 *
	 * @return PartyLinkRecordInterface&Entity The link as stored.
	 *
	 * @throws Exception 400 for an undeclared kind or role, 404 for an unknown party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function addParty(string $objectUuid, int $registerId, int|string|null $schemaId, array $payload): PartyLinkRecordInterface&Entity {
		$target = new PartyLinkTarget(objectUuid: $objectUuid, registerId: $registerId, schemaId: self::intOrNull(value: $schemaId));
		$request = new PartyLinkRequest(
			target: $target,
			partyUuid: self::partyUuidOf(payload: $payload),
			role: self::text(value: ($payload['role'] ?? null))
		);
		$this->assertAcceptedParty(request: $request, schemaId: $schemaId);
		return $this->linkParty(request: $request, payload: $payload);
	}//end addParty()

	/**
	 * Give a party a role on an object outside a request, recording a named linker.
	 *
	 * The trusted path an example set writes through: `occ` has no signed-in
	 * user, so the caller names who links. The same kind and role checks run.
	 *
	 * @param ObjectEntity $object The object the party goes on; its uuid, register and schema are recorded.
	 * @param array<string, mixed> $payload `partyUuid`, `role`, `validFrom`, `validUntil`, `note`, `primary`.
	 * @param string $linkedBy Who links the party, such as the app that ships an example set.
	 *
	 * @return PartyLinkRecordInterface&Entity The link as stored.
	 *
	 * @throws Exception 400 for an undeclared kind or role, 404 for an unknown party.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
	 */
	public function importParty(ObjectEntity $object, array $payload, string $linkedBy): PartyLinkRecordInterface&Entity {
		$request = new PartyLinkRequest(
			target: self::targetOf(object: $object),
			partyUuid: self::partyUuidOf(payload: $payload),
			role: self::text(value: ($payload['role'] ?? null)),
			linkedBy: $linkedBy
		);
		$this->assertAcceptedParty(request: $request, schemaId: $object->getSchema());
		return $this->linkParty(request: $request, payload: $payload);
	}//end importParty()

	/**
	 * Give a party a role on an object, as the signed-in user, with the kind and role checks.
	 *
	 * @param ObjectEntity         $object  The object; its uuid, register and schema are recorded.
	 * @param array<string, mixed> $payload `partyUuid`, `role`, `validFrom`, `validUntil`, `note`, `primary`.
	 *
	 * @return PartyLinkRecordInterface&Entity The link as stored.
	 *
	 * @throws Exception 400 for an undeclared kind or role, 404 for an unknown party.
	 */
	private function addToObject(ObjectEntity $object, array $payload): PartyLinkRecordInterface&Entity {
		$request = new PartyLinkRequest(
			target: self::targetOf(object: $object),
			partyUuid: self::partyUuidOf(payload: $payload),
			role: self::text(value: ($payload['role'] ?? null))
		);
		$this->assertAcceptedParty(request: $request, schemaId: $object->getSchema());
		return $this->linkParty(request: $request, payload: $payload);
	}//end addToObject()

	/**
	 * The object, register and numeric schema id a link on an object records.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return PartyLinkTarget The target.
	 */
	private static function targetOf(ObjectEntity $object): PartyLinkTarget {
		return new PartyLinkTarget(
			objectUuid: (string)$object->getUuid(),
			registerId: (int)$object->getRegister(),
			schemaId: self::intOrNull(value: $object->getSchema())
		);
	}//end targetOf()

	/**
	 * The party a payload names.
	 *
	 * @param array<string, mixed> $payload The link fields.
	 *
	 * @return string The party uuid.
	 *
	 * @throws Exception 400 when the payload names no party.
	 */
	private static function partyUuidOf(array $payload): string {
		$partyUuid = trim((string)($payload['partyUuid'] ?? ''));
		if ($partyUuid === '') {
			throw new Exception('partyUuid is required', 400);
		}

		return $partyUuid;
	}//end partyUuidOf()

	/**
	 * Link the party once the kind and role checks passed, as the signed-in user or the named linker.
	 *
	 * @param PartyLinkRequest     $request The object, party, role and named linker.
	 * @param array<string, mixed> $payload The link fields: period, note and primary flag.
	 *
	 * @return PartyLinkRecordInterface&Entity The link as stored.
	 *
	 * @throws Exception 404 for an unknown party, 401 when nobody links.
	 */
	private function linkParty(PartyLinkRequest $request, array $payload): PartyLinkRecordInterface&Entity {
		$link = $this->applyPeriodAndNote(link: $this->records->writer->write(request: $request), payload: $payload);
		if (($payload['primary'] ?? false) === true) {
			$link = $this->markPrimary(objectUuid: $request->target->objectUuid, link: $link);
		}

		$this->events->linked(link: $link);

		return $link;
	}//end linkParty()

	/**
	 * Take a party off an object: every role, or the one named.
	 *
	 * @param string       $objectUuid The object uuid.
	 * @param PartyHolding $holding    The party, and only this role or null for all.
	 *
	 * @return int How many roles went.
	 *
	 * @throws Exception 404 when the party holds no such role.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function removeParty(string $objectUuid, PartyHolding $holding): int {
		$links = $this->records->links->findPartiesForObject(objectUuid: $objectUuid);
		return $this->unlinkAll(targets: array_values(array_filter($links, $holding->matches(...))));
	}//end removeParty()

	/**
	 * Delete each link and announce it.
	 *
	 * @param array<int, PartyLinkRecordInterface&Entity> $targets The party's links to remove.
	 *
	 * @return int How many roles went.
	 *
	 * @throws Exception 404 when there is no link to remove.
	 */
	private function unlinkAll(array $targets): int {
		if ($targets === []) {
			throw new Exception('Party link not found', 404);
		}

		foreach ($targets as $link) {
			$this->records->links->delete($link);
			$this->events->unlinked(link: $link);
		}

		return count($targets);
	}//end unlinkAll()

	/**
	 * Replace the party the object is filed against, and record it.
	 *
	 * An intake filed on the wrong person is an AVG incident, not a typo, so
	 * the change writes one audit entry naming the party that went, the party
	 * that came, and the actor.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string $partyUuid The party that becomes primary.
	 * @param string|null $role The role the new primary party holds.
	 *
	 * @return PartyLinkRecordInterface&Entity The new primary link.
	 *
	 * @throws Exception 400 for an undeclared kind or role, 404 for an unknown party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function replacePrimaryParty(ObjectEntity $object, string $partyUuid, ?string $role = null): PartyLinkRecordInterface&Entity {
		$previous = $this->records->links->findPrimaryParty(objectUuid: (string)($object->getUuid() ?? ''));
		$link = $this->addToObject(object: $object, payload: ['partyUuid' => $partyUuid, 'role' => $role, 'primary' => true]);

		// The party as the caller named it, exactly as before the link was stored.
		$context = array_replace(self::replacement(previous: $previous, link: $link), ['to' => $partyUuid]);
		$this->records->audit->writeObjectEvent(entry: new ObjectAuditEntry(object: $object, action: self::PRIMARY_REPLACED_ACTION, context: $context));

		return $link;
	}//end replacePrimaryParty()

	/**
	 * The audit context of a primary-party replacement: who went, who came, in which role.
	 *
	 * @param (PartyLinkRecordInterface&Entity)|null $previous The primary link that went, if any.
	 * @param PartyLinkRecordInterface&Entity      $link     The new primary link.
	 *
	 * @return array<string, string|null> The context.
	 */
	private static function replacement((PartyLinkRecordInterface&Entity)|null $previous, PartyLinkRecordInterface&Entity $link): array {
		return [
			'from' => ($previous?->getPartyUuid() ?? null),
			'fromName' => ($previous?->getDisplayName() ?? null),
			'to' => $link->getPartyUuid(),
			'toName' => $link->getDisplayName(),
			'role' => $link->getRole(),
		];
	}//end replacement()

	/**
	 * Refuse a party kind or a role the schema does not accept, naming it.
	 *
	 * A schema that declares no party kinds accepts every kind, which is what
	 * keeps a register written before the party model behaving as it did. The
	 * trusted import (a named linker, no user) finds the party without RBAC, a
	 * request with its caller's rights.
	 *
	 * @param PartyLinkRequest $request  The party being added and its role; a named linker finds the party without RBAC.
	 * @param int|string|null  $schemaId The object's schema id, uuid or slug.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the kind or the role, 404 when the party is unknown.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	private function assertAcceptedParty(PartyLinkRequest $request, int|string|null $schemaId): void {
		$kinds = $this->declaredKinds(schemaId: $schemaId);
		if ($kinds === []) {
			return;
		}

		$definition = $this->definitionOfParty(partyUuid: $request->partyUuid, unscoped: $request->namesLinker());
		$accepted   = self::acceptedKind(kinds: $kinds, kind: $definition->kind());
		$this->assertRoleOfKind(accepted: $accepted, role: $request->role);
	}//end assertAcceptedParty()

	/**
	 * The party kinds the object's schema accepts; none when there is no
	 * schema to read, so every party is accepted.
	 *
	 * @param int|string|null $schemaId The object's schema.
	 *
	 * @return array<int, array<string, mixed>> The kinds.
	 */
	private function declaredKinds(int|string|null $schemaId): array {
		$schema = $this->schemaOf(schemaId: $schemaId);
		if ($schema === null) {
			return [];
		}

		return (new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'partyKinds');
	}//end declaredKinds()

	/**
	 * The declaration of the party being linked.
	 *
	 * @param string $partyUuid The party's uuid.
	 * @param bool $unscoped Whether to read it without RBAC (a trusted import).
	 *
	 * @return PartyDefinition The declaration.
	 *
	 * @throws Exception 404 when the party is not found, 400 when it is not a party.
	 */
	private function definitionOfParty(string $partyUuid, bool $unscoped): PartyDefinition {
		$party = match ($unscoped) {
			true  => $this->parties->findUnscoped(uuid: $partyUuid),
			false => $this->parties->find(partyUuid: $partyUuid),
		};

		if ($party === null) {
			throw new Exception('Party not found', 404);
		}

		$definition = $this->parties->definitionFor(party: $party);
		if ($definition === null) {
			throw new Exception('Object "' . $partyUuid . '" is not a party: its schema declares no party model', 400);
		}

		return $definition;
	}//end definitionOfParty()

	/**
	 * The first declared kind with the party's kind as its key.
	 *
	 * @param array<int, array<string, mixed>> $kinds The declared kinds.
	 * @param string $kind The party's kind.
	 *
	 * @return array<string, mixed> The accepted kind.
	 *
	 * @throws Exception 400 when no declared kind matches, naming every declared key.
	 */
	private static function acceptedKind(array $kinds, string $kind): array {
		foreach ($kinds as $declared) {
			if ($declared['key'] === $kind) {
				return $declared;
			}
		}

		$keys = array_map(static fn (array $declared): string => $declared['key'], $kinds);
		throw new Exception(
			'Party kind "' . $kind . '" is not one of: ' . implode(', ', $keys),
			400
		);
	}//end acceptedKind()

	/**
	 * Refuse a role the accepted kind does not name; a kind naming none takes any.
	 *
	 * @param array<string, mixed> $accepted The accepted kind entry.
	 * @param string|null $role The role.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the kind and its roles.
	 */
	private function assertRoleOfKind(array $accepted, ?string $role): void {
		$roles = self::declaredRoles(accepted: $accepted);
		if ($roles === [] || $role === null || in_array($role, $roles, true) === true) {
			return;
		}

		throw new Exception(
			'Party kind "' . $accepted['key'] . '" holds only the roles: ' . implode(', ', $roles),
			400
		);
	}//end assertRoleOfKind()

	/**
	 * The roles a kind declares; none when it names no list of roles.
	 *
	 * @param array<string, mixed> $accepted The accepted kind.
	 *
	 * @return array<int, mixed> The roles.
	 */
	private static function declaredRoles(array $accepted): array {
		$roles = ($accepted['roles'] ?? null);
		if (is_array($roles) === false) {
			return [];
		}

		return $roles;
	}//end declaredRoles()

	/**
	 * Make one link the object's primary party, and no other.
	 *
	 * @param string $objectUuid The object uuid.
	 * @param PartyLinkRecordInterface&Entity $link The link that becomes primary.
	 *
	 * @return PartyLinkRecordInterface&Entity The stored link.
	 */
	private function markPrimary(string $objectUuid, PartyLinkRecordInterface&Entity $link): PartyLinkRecordInterface&Entity {
		foreach ($this->records->links->findPartiesForObject(objectUuid: $objectUuid) as $other) {
			// The natural key, not the row id: the link that just came back
			// from the writer may not carry an id the caller can compare, and
			// an id comparison that matches everything would leave the old
			// primary party standing beside the new one.
			$isSameRow = ($other->getContactUid() === $link->getContactUid() && $other->getRole() === $link->getRole());
			if ($isSameRow === true || $other->getPrimaryParty() !== true) {
				continue;
			}

			$other->setPrimaryParty(false);
			$this->records->links->update($other);
		}

		$link->setPrimaryParty(true);

		return $this->records->links->update($link);
	}//end markPrimary()

	/**
	 * Set validity and note from a payload; a key absent is left alone, empty clears.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return PartyLinkRecordInterface&Entity The stored link, unchanged when the payload carried none of the keys.
	 */
	private function applyPeriodAndNote(PartyLinkRecordInterface&Entity $link, array $payload): PartyLinkRecordInterface&Entity {
		$touched = $this->applyPeriod(link: $link, payload: $payload);

		if (array_key_exists('note', $payload) === true) {
			$link->setNote(self::text(value: $payload['note']));
			$touched = true;
		}

		if ($touched === false) {
			return $link;
		}

		return $this->records->links->update($link);
	}//end applyPeriodAndNote()

	/**
	 * Set the validity dates a payload carries; a key absent is left alone, empty clears.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried a validity date.
	 */
	private function applyPeriod(PartyLinkRecordInterface&Entity $link, array $payload): bool {
		$touched = false;
		foreach (['validFrom' => 'setValidFrom', 'validUntil' => 'setValidUntil'] as $key => $setter) {
			if (array_key_exists($key, $payload) === false) {
				continue;
			}

			$link->{$setter}(self::dateOrNull(value: $payload[$key]));
			$touched = true;
		}

		return $touched;
	}//end applyPeriod()

	/**
	 * The schema behind an id, null when there is none.
	 *
	 * @param int|string|null $schemaId The schema id, uuid or slug.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOf(int|string|null $schemaId): ?Schema {
		if (in_array($schemaId, [null, '', 0], true) === true) {
			return null;
		}

		try {
			return $this->schemas->find($schemaId);
		} catch (Throwable) {
			return null;
		}
	}//end schemaOf()

	/**
	 * An int id, or null when the value does not name one.
	 *
	 * @param int|string|null $value The value.
	 *
	 * @return int|null The id.
	 */
	private static function intOrNull(int|string|null $value): ?int {
		if ($value === null || (is_string($value) === true && ctype_digit($value) === false)) {
			return null;
		}

		return (int)$value;
	}//end intOrNull()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The text.
	 */
	private static function text(mixed $value): ?string {
		if (is_scalar($value) === false) {
			return null;
		}

		$text = trim((string)$value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()

	/**
	 * A date from a payload value, null when empty or unreadable.
	 *
	 * @param mixed $value A `Y-m-d` string.
	 *
	 * @return DateTime|null The date.
	 */
	private static function dateOrNull(mixed $value): ?DateTime {
		$text = self::text(value: $value);
		if ($text === null) {
			return null;
		}

		try {
			return new DateTime($text);
		} catch (Throwable) {
			return null;
		}
	}//end dateOrNull()
}//end class
