<?php

/**
 * SearchedPartyRelationshipRecords: relationship records found through the object search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use Psr\Container\ContainerInterface;

/**
 * Asks the one object search for the relationship records naming a party, in every register holding the schema.
 *
 * The search is taken from the container at call time: the permission
 * evaluator asks this, and the object service depends on that evaluator.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class SearchedPartyRelationshipRecords implements PartyRelationshipRecordsInterface {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface         $container Resolves the object search lazily.
	 * @param RegisterMapperInterface    $registers Finds the registers holding the schema.
	 * @param ContactLinkMapperInterface $links     The party links on a record.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterMapperInterface $registers,
		private readonly ContactLinkMapperInterface $links,
	) {
	}//end __construct()

	/**
	 * The records of a relationship schema whose property names this party.
	 *
	 * @param int    $schemaId  The relationship schema.
	 * @param string $property  The property holding the party reference.
	 * @param string $partyUuid The party.
	 *
	 * @return array<string, array<string, mixed>> Record uuid => the record's data.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	#[\Override]
	public function recordsNaming(int $schemaId, string $property, string $partyUuid): array {
		$objects = $this->container->get(ObjectOperationsInterface::class);
		$records = [];
		foreach ($this->registers->getAllRegisterIdsWithSchema(schemaId: $schemaId) as $registerId) {
			$found = $objects->searchObjects(
				query: [
					'@self' => ['register' => (string)$registerId, 'schema' => (string)$schemaId],
					$property => $partyUuid,
				],
				_rbac: false,
				_multitenancy: false
			);
			$records = array_replace($records, self::dataByUuid(found: $found));
		}

		return $records;
	}//end recordsNaming()

	/**
	 * The data of every found record that has a uuid, by uuid.
	 *
	 * @param mixed $found What the search answered.
	 *
	 * @return array<string, array<string, mixed>> Record uuid => the record's data; empty when the answer is not a list.
	 */
	private static function dataByUuid(mixed $found): array {
		$records = [];
		if (is_array($found) === false) {
			return $records;
		}

		foreach ($found as $object) {
			if (($object instanceof ObjectEntity) === true && is_string($object->getUuid()) === true) {
				$records[$object->getUuid()] = $object->getObject();
			}
		}

		return $records;
	}//end dataByUuid()

	/**
	 * The parties a record belongs to today.
	 *
	 * @param string             $objectUuid The record.
	 * @param array<int, string> $roles      The roles that make it the party's; empty means the primary party only.
	 * @param DateTime           $today      The day of evaluation.
	 *
	 * @return array<int, string> The party uuids, each once.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	#[\Override]
	public function partiesOfRecord(string $objectUuid, array $roles, DateTime $today): array {
		$parties = [];
		foreach ($this->links->findPartiesForObject($objectUuid) as $link) {
			if (self::isActivePartyLink(link: $link, today: $today) === true && self::belongsVia(link: $link, roles: $roles) === true) {
				$parties[(string)$link->getPartyUuid()] = true;
			}
		}

		return array_map('strval', array_keys($parties));
	}//end partiesOfRecord()

	/**
	 * Whether a link is a party link that holds on the given day.
	 *
	 * @param mixed    $link  The link as found.
	 * @param DateTime $today The day of evaluation.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true ContactLink $link
	 */
	private static function isActivePartyLink(mixed $link, DateTime $today): bool {
		return ($link instanceof ContactLink) === true && $link->isPartyLink() === true && $link->isActiveOn(today: $today) === true;
	}//end isActivePartyLink()

	/**
	 * Whether a party link makes the record the party's: by one of the roles, or as primary party when no role is named.
	 *
	 * @param ContactLink        $link  The party link.
	 * @param array<int, string> $roles The roles that make it the party's.
	 *
	 * @return bool
	 */
	private static function belongsVia(ContactLink $link, array $roles): bool {
		if (in_array(trim((string)($link->getRole() ?? '')), $roles, true) === true) {
			return true;
		}

		return $roles === [] && $link->getPrimaryParty() === true;
	}//end belongsVia()
}//end class
