<?php

/**
 * BRP Family Tree
 *
 * Selects a resident's current partners and children from a BRP answer and
 * turns the living relatives into minimised family rows with keyed references.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCP\IConfig;

/**
 * Pure family-lookup steps of the BRP provider (design D1, D3).
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
 */
final class BrpFamilyTree {
	/**
	 * At most this many relatives are asked in the second call (design D1).
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public const MAX_RELATIVES = 20;

	/**
	 * Length of a family reference: a truncated hex HMAC (design D3).
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public const REFERENCE_LENGTH = 32;

	/**
	 * Constructor.
	 *
	 * @param IConfig|null $config System config; its `secret` keys the family references.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function __construct(private ?IConfig $config = null) {
	}//end __construct()


	/**
	 * The current relatives of the asked relations, as BSN => relation.
	 *
	 * @param array<string,mixed> $resident  The resident as the BRP answered.
	 * @param array<int,string>   $relations The asked relations (`partner`, `child`).
	 *
	 * @return array<string,string> BSN => relation.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function selectedRelatives(array $resident, array $relations): array {
		$candidates = array_intersect_key($this->currentRelatives(resident: $resident), array_flip($relations));

		return $this->relationByBsn(candidates: $candidates);
	}//end selectedRelatives()

	/**
	 * The current partners and the children of a resident, by relation.
	 *
	 * A partner whose partnership has ended (`ontbindingHuwelijkPartnerschap`
	 * holds anything) is left out.
	 *
	 * @param array<string,mixed> $resident The resident as the BRP answered.
	 *
	 * @return array{partner: array<int,array<string,mixed>>, child: array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	private function currentRelatives(array $resident): array {
		$partners = [];
		foreach ((array)($resident['partners'] ?? []) as $partner) {
			if (is_array($partner) === true && empty($partner['ontbindingHuwelijkPartnerschap']) === true) {
				$partners[] = $partner;
			}
		}

		$children = array_values(array_filter((array)($resident['kinderen'] ?? []), 'is_array'));

		return ['partner' => $partners, 'child' => $children];
	}//end currentRelatives()

	/**
	 * Each relative's BSN with its relation, at most MAX_RELATIVES, first relation wins.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $candidates Relatives by relation.
	 *
	 * @return array<string,string> BSN => relation.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	private function relationByBsn(array $candidates): array {
		$relationOf = [];
		foreach ($candidates as $relation => $people) {
			foreach ($people as $person) {
				$relativeBsn = trim((string)($person['burgerservicenummer'] ?? ''));
				if ($relativeBsn === '' || isset($relationOf[$relativeBsn]) === true) {
					continue;
				}

				$relationOf[$relativeBsn] = (string)$relation;
			}
		}

		return array_slice($relationOf, 0, self::MAX_RELATIVES, true);
	}//end relationByBsn()

	/**
	 * The minimised answer rows for the relatives the second call returned.
	 *
	 * @param BrpResidentScope    $resident The resident's BSN (keys the references), address
	 *                                      object id, and whether only relatives there count.
	 * @param array<string,mixed> $calls    The calls (`familyCalls()`): the `relatives` as the BRP
	 *                                      answered and `relationOf`, BSN => relation of those asked.
	 *
	 * @return array<int,array{reference: string, name: string, relation: string, birthYear: int|null, sameAddress: bool}>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function familyResults(BrpResidentScope $resident, array $calls): array {
		$secret  = $this->instanceSecret();
		$results = [];
		foreach ($this->livingRelatives(relatives: $calls['relatives'], relationOf: $calls['relationOf']) as $relative) {
			$relativeBsn = (new BrpPersonFacts())->bsnOf(person: $relative);
			$sameAddress = (new BrpPersonFacts())->livesAt(person: $relative, address: $resident->address);
			if ($resident->sameAddressOnly === true && $sameAddress === false) {
				continue;
			}

			$reference = $this->familyReference(residentBsn: $resident->bsn, relativeBsn: $relativeBsn, secret: $secret);
			$facts     = ['reference' => $reference, 'relation' => $calls['relationOf'][$relativeBsn], 'sameAddress' => $sameAddress];
			$results[] = $this->familyRow(person: $relative, facts: $facts);
		}//end foreach

		return $results;
	}//end familyResults()

	/**
	 * One minimised answer row: never a BSN, a full birth date or an address.
	 *
	 * @param array<string,mixed> $person The relative as the BRP answered.
	 * @param array<string,mixed> $facts  The relative's `reference`, `relation` and `sameAddress`.
	 *
	 * @return array{reference: string, name: string, relation: string, birthYear: int|null, sameAddress: bool}
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	private function familyRow(array $person, array $facts): array {
		return [
			'reference' => $facts['reference'],
			'name' => (new BrpPersonFacts())->displayName(person: $person),
			'relation' => $facts['relation'],
			'birthYear' => (new BrpPersonFacts())->birthYearOf(person: $person),
			'sameAddress' => $facts['sameAddress'],
		];
	}//end familyRow()

	/**
	 * The relatives the second call returned that were asked for and are alive.
	 *
	 * @param array<int,array<string,mixed>> $relatives  The relatives as the BRP answered.
	 * @param array<string,string>           $relationOf BSN => relation, of the relatives asked.
	 *
	 * @return array<int,array<string,mixed>> The asked, living relatives, in answer order.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function livingRelatives(array $relatives, array $relationOf): array {
		return array_values(
			array_filter(
				$relatives,
				static fn (array $relative): bool => isset($relationOf[(new BrpPersonFacts())->bsnOf(person: $relative)]) === true
					&& empty($relative['overlijden']) === true
			)
		);
	}//end livingRelatives()

	/**
	 * The reference of one relative: HMAC-SHA256 over resident and relative, truncated (design D3).
	 *
	 * @param string $residentBsn The resident's BSN.
	 * @param string $relativeBsn The relative's BSN.
	 * @param string $secret      The instance secret.
	 *
	 * @return string 32 hex characters.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function familyReference(string $residentBsn, string $relativeBsn, string $secret): string {
		return substr(hash_hmac('sha256', $residentBsn . ':' . $relativeBsn, $secret), 0, self::REFERENCE_LENGTH);
	}//end familyReference()

	/**
	 * The BSNs of a resident's current relatives, at most MAX_RELATIVES.
	 *
	 * @param array<string,mixed> $resident The resident as the BRP answered.
	 *
	 * @return array<int,int|string>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function relativeBsns(array $resident): array {
		return array_keys($this->relationByBsn(candidates: $this->currentRelatives(resident: $resident)));
	}//end relativeBsns()

	/**
	 * The instance secret that keys the family references, or '' without one.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function instanceSecret(): string {
		if ($this->config === null) {
			return '';
		}

		return (string)$this->config->getSystemValueString('secret', '');
	}//end instanceSecret()
}//end class
