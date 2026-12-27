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
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\PublicationRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Db\Entity;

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
	 * @param ContactLinkMapperInterface $links    The link rows, for the parties on an object.
	 * @param PartyServiceInterface      $parties  The party records.
	 * @param ObjectReadCheckInterface   $readable Whether the caller may read one of a party's objects.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PartyServiceInterface $parties,
		private readonly ObjectReadCheckInterface $readable,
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
	 * and its link rows carry no organisation. Each object is therefore asked
	 * of the object read check, the same RBAC and multitenancy answer
	 * `GET /api/objects/{register}/{schema}/{id}` gives, so the party read never
	 * names an object the caller could not open (openregister#3975 finding 1).
	 * A link that names no register or schema cannot be asked and is left out.
	 *
	 * @param string $partyUuid The party.
	 *
	 * @return array<int, string> The readable object uuids, each once, newest link first.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	#[\Override]
	public function objectsOfParty(string $partyUuid): array {
		$uuids = [];
		foreach ($this->links->findByPartyUuid(partyUuid: $partyUuid) as $link) {
			$ref = self::refOf(link: $link);
			if ($ref === null || in_array($ref->id, $uuids, true) === true) {
				continue;
			}

			if ($this->readable->isReadable(ref: $ref) === true) {
				$uuids[] = $ref->id;
			}
		}

		return $uuids;
	}//end objectsOfParty()

	/**
	 * The address of a link's object, or null when the link does not name its object, register and schema.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The link row.
	 *
	 * @return ObjectRef|null The address.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	private static function refOf(PartyLinkRecordInterface&Entity $link): ?ObjectRef {
		$uuid = (string)($link->getObjectUuid() ?? '');
		$registerId = (int)($link->getRegisterId() ?? 0);
		$schemaId = (int)($link->getSchemaId() ?? 0);
		if ($uuid === '' || $registerId <= 0 || $schemaId <= 0) {
			return null;
		}

		return new ObjectRef(register: $registerId, schema: $schemaId, id: $uuid);
	}//end refOf()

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
	#[\Override]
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
	#[\Override]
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
	 * @param PartyLinkRecordInterface&Entity $link The link.
	 *
	 * @return array<int, array<string, string|null>> One entry per indicator, each
	 *         carrying `party`, `partyKind`, `role`, `key`, `label`, `effect` and `note`.
	 */
	private function indicatorsOfLink(PartyLinkRecordInterface&Entity $link): array {
		$party = $this->partyOf(link: $link);
		if ($party === null) {
			return [];
		}

		return self::stamped(indicators: $this->parties->indicators(party: $party), link: $link);
	}//end indicatorsOfLink()

	/**
	 * The party a link points at, or null when it names none or the party is gone.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The link.
	 *
	 * @return ObjectEntity|null The party.
	 */
	private function partyOf(PartyLinkRecordInterface&Entity $link): ?ObjectEntity {
		$partyUuid = self::partyUuidOf(link: $link);
		if ($partyUuid === '') {
			return null;
		}

		return $this->parties->find(partyUuid: $partyUuid);
	}//end partyOf()

	/**
	 * The party uuid a link names, '' when none.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The link.
	 *
	 * @return string The uuid.
	 */
	private static function partyUuidOf(PartyLinkRecordInterface&Entity $link): string {
		return (string)($link->getPartyUuid() ?? '');
	}//end partyUuidOf()

	/**
	 * Each indicator stamped with the link's party, party kind and role.
	 *
	 * @param array<int, array<string, string|null>> $indicators The party's indicators.
	 * @param PartyLinkRecordInterface&Entity                            $link       The link.
	 *
	 * @return array<int, array<string, string|null>> The stamped indicators.
	 */
	private static function stamped(array $indicators, PartyLinkRecordInterface&Entity $link): array {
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
