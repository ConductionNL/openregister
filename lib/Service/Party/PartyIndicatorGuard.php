<?php

/**
 * An indicator on a party, evaluated where the act happens.
 *
 * An indicator that only renders is an indicator somebody misses. Each one
 * declares what it does — warn the reader, refuse publication, refuse an
 * outbound message — and this guard is what the act calls before it acts.
 * The refusal names the indicator and the party, because "publication
 * refused" with no name is a refusal nobody can act on.
 *
 * The indicators are read from the party's side: the link table is indexed
 * on the party uuid, so every object a party holds a role on is one query
 * and setting an indicator writes the party and nothing else.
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

use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;

/**
 * Evaluates the declared effect of every indicator on every party of an object.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
 */
class PartyIndicatorGuard implements PartyIndicatorGuardInterface, PartySendRefusalInterface, PublicationRefusalInterface {

	/**
	 * The effect refusing a publication.
	 */
	public const EFFECT_REFUSE_PUBLICATION = 'refuse-publication';

	/**
	 * The effect refusing an outbound message.
	 */
	public const EFFECT_REFUSE_SEND = 'refuse-send';

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface    $links    The link rows, for the parties on an object.
	 * @param PartyServiceInterface         $parties  The party records.
	 * @param MagicAccessPredicateInterface $readable Which of a party's objects the caller may read.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PartyServiceInterface $parties,
		private readonly MagicAccessPredicateInterface $readable,
	) {
	}//end __construct()

	/**
	 * Every indicator every party on an object carries, each naming its party.
	 *
	 * Reading the object's indicators never writes the object: the indicator
	 * lives on the party, and three cases of one party read the same row.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return array<int, array<string, string|null>> One entry per indicator, each
	 *         carrying `party`, `partyKind`, `role`, `key`, `label`, `effect` and `note`.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function indicatorsForObject(string $objectUuid): array {
		$found = [];
		foreach ($this->links->findPartiesForObject(objectUuid: $objectUuid) as $link) {
			foreach ($this->indicatorsOfLink(link: $link) as $indicator) {
				$found[] = $indicator;
			}
		}

		return $found;
	}//end indicatorsForObject()

	/**
	 * Every object a party holds a role on that the caller may read, by uuid.
	 *
	 * A party is ordinarily linked to objects in more than one organisation,
	 * and its link rows carry no organisation. Each uuid is therefore asked of
	 * the read filter of its own register and schema table, the same RBAC and
	 * multitenancy filter `GET /api/objects/{register}/{schema}/{id}` applies,
	 * so the party read never names an object the caller could not open
	 * (openregister#3975 finding 1). A link that names no register or schema
	 * cannot be asked and is left out, as is a table whose check fails.
	 *
	 * @param string $partyUuid The party.
	 *
	 * @return array<int, string> The readable object uuids, each once, newest link first.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function objectsOfParty(string $partyUuid): array {
		$uuids = [];
		$tables = [];
		foreach ($this->links->findByPartyUuid(partyUuid: $partyUuid) as $link) {
			$uuid = (string)($link->getObjectUuid() ?? '');
			$table = self::tableOf(link: $link);
			if ($uuid === '' || $table === null || in_array($uuid, $uuids, true) === true) {
				continue;
			}

			$uuids[] = $uuid;
			$tables[$table][] = $uuid;
		}

		$readable = [];
		foreach ($tables as $table => $inTable) {
			[$registerId, $schemaId] = array_map('intval', explode(':', $table));
			$readable = array_merge(
				$readable,
				$this->readable->filterReadableUuids(registerId: $registerId, schemaId: $schemaId, uuids: $inTable)
			);
		}

		return array_values(array_filter($uuids, static fn (string $uuid): bool => in_array($uuid, $readable, true)));
	}//end objectsOfParty()

	/**
	 * The register and schema table a link's object lives in, as "register:schema", or null when the link does not say.
	 *
	 * @param ContactLink $link The link row.
	 *
	 * @return string|null The table key.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	private static function tableOf(ContactLink $link): ?string {
		$registerId = (int)($link->getRegisterId() ?? 0);
		$schemaId = (int)($link->getSchemaId() ?? 0);
		if ($registerId <= 0 || $schemaId <= 0) {
			return null;
		}

		return $registerId . ':' . $schemaId;
	}//end tableOf()

	/**
	 * Refuse to publish an object when a party on it says so.
	 *
	 * @param string $objectUuid The object about to be published.
	 *
	 * @return void
	 *
	 * @throws Exception 403 naming the indicator and the party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function assertPublicationAllowed(string $objectUuid): void {
		foreach ($this->indicatorsForObject(objectUuid: $objectUuid) as $indicator) {
			if ($indicator['effect'] !== self::EFFECT_REFUSE_PUBLICATION) {
				continue;
			}

			throw new Exception(
				'Publication is refused by the indicator "' . $indicator['label'] . '" on party "'
				. $indicator['party'] . '"',
				403
			);
		}
	}//end assertPublicationAllowed()

	/**
	 * The label of the indicator refusing an outbound message to one party,
	 * or null when nothing refuses it.
	 *
	 * The send refuses PER PARTY rather than per object: one protected party
	 * on a case must not silence the letter to the other five. The caller
	 * leaves that party out and says which indicator did it, because a
	 * recipient list that is quietly shorter than the party list is a bug
	 * nobody can see.
	 *
	 * @param string $partyUuid The party.
	 *
	 * @return string|null The refusing indicator's label.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function sendRefusalFor(string $partyUuid): ?string {
		$party = $this->parties->find(partyUuid: $partyUuid);
		if ($party === null) {
			return null;
		}

		foreach ($this->parties->indicators(party: $party) as $indicator) {
			if ($indicator['effect'] === self::EFFECT_REFUSE_SEND) {
				return $indicator['label'];
			}
		}

		return null;
	}//end sendRefusalFor()

	/**
	 * The indicators behind one link, each stamped with its party and role.
	 *
	 * @param ContactLink $link The link.
	 *
	 * @return array<int, array<string, string|null>> One entry per indicator, each
	 *         carrying `party`, `partyKind`, `role`, `key`, `label`, `effect` and `note`.
	 */
	private function indicatorsOfLink(ContactLink $link): array {
		$party = $this->partyOf(link: $link);
		if ($party === null) {
			return [];
		}

		return self::stamped(indicators: $this->parties->indicators(party: $party), link: $link);
	}//end indicatorsOfLink()

	/**
	 * The party a link points at, or null when it names none or the party is gone.
	 *
	 * @param ContactLink $link The link.
	 *
	 * @return ObjectEntity|null The party.
	 */
	private function partyOf(ContactLink $link): ?ObjectEntity {
		$partyUuid = self::partyUuidOf(link: $link);
		if ($partyUuid === '') {
			return null;
		}

		return $this->parties->find(partyUuid: $partyUuid);
	}//end partyOf()

	/**
	 * The party uuid a link names, '' when none.
	 *
	 * @param ContactLink $link The link.
	 *
	 * @return string The uuid.
	 */
	private static function partyUuidOf(ContactLink $link): string {
		return (string)($link->getPartyUuid() ?? '');
	}//end partyUuidOf()

	/**
	 * Each indicator stamped with the link's party, party kind and role.
	 *
	 * @param array<int, array<string, string|null>> $indicators The party's indicators.
	 * @param ContactLink                            $link       The link.
	 *
	 * @return array<int, array<string, string|null>> The stamped indicators.
	 */
	private static function stamped(array $indicators, ContactLink $link): array {
		$found = [];
		foreach ($indicators as $indicator) {
			$found[] = array_merge(
				[
					'party' => self::partyUuidOf(link: $link),
					'partyKind' => $link->getPartyKind(),
					'role' => $link->getRole(),
				],
				$indicator
			);
		}

		return $found;
	}//end stamped()
}//end class
