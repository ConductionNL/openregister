<?php

/**
 * Selects, filters and references a resident's relatives for BrpPersonProvider.
 *
 * Which partners and children of a resident are asked (current partners, at
 * most 20 relatives), which of the answered relatives are kept (living, asked,
 * optionally on the same address), and the opaque HMAC reference that stands in
 * for a relative's BSN. No call is made here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The pure selection and minimisation steps of a family lookup.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */
class BrpFamilySelection {

	/**
	 * At most this many relatives are asked in the second call (design D1).
	 */
	public const MAX_RELATIVES = 20;

	/**
	 * Length of a family reference: a truncated hex HMAC (design D3).
	 */
	public const REFERENCE_LENGTH = BrpFamilyReferenceKey::LENGTH;


	/**
	 * The current relatives of the asked relations, as BSN => relation.
	 *
	 * @param array<string,mixed> $resident  The resident as the BRP answered.
	 * @param array<int,string>   $relations The asked relations (`partner`, `child`).
	 *
	 * @return array<string,string> BSN => relation.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function selected(array $resident, array $relations): array {
		$candidates = array_intersect_key($this->currentRelatives(resident: $resident), array_flip($relations));

		return $this->relationByBsn(candidates: $candidates);
	}//end selected()

	/**
	 * The BSNs of a resident's current relatives, at most MAX_RELATIVES.
	 *
	 * @param array<string,mixed> $resident The resident as the BRP answered it.
	 *
	 * @return array<int,int|string>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function relativeBsns(array $resident): array {
		return array_keys($this->relationByBsn(candidates: $this->currentRelatives(resident: $resident)));
	}//end relativeBsns()


	/**
	 * Whether a reference can be resolved at all: a resident BSN, an instance secret and a well-formed reference.
	 *
	 * @param string $residentBsn The trimmed resident's BSN.
	 * @param string $reference   The trimmed, lowercased reference.
	 * @param string $secret      The instance secret.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function canResolve(string $residentBsn, string $reference, string $secret): bool {
		return $residentBsn !== ''
			&& $secret !== ''
			&& preg_match('/^[0-9a-f]{' . self::REFERENCE_LENGTH . '}$/', $reference) === 1;
	}//end canResolve()

	/**
	 * The resident's current relative whose reference matches, or null (design D3).
	 *
	 * @param array<string,mixed>                                          $resident The resident as the BRP answered it.
	 * @param array{residentBsn: string, reference: string, secret: string} $identity The resident's BSN, the reference
	 *                                                                               and the secret that keys it.
	 *
	 * @return string|null The relative's BSN, or null.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function relativeWithReference(array $resident, array $identity): ?string {
		foreach ($this->relativeBsns(resident: $resident) as $relativeBsn) {
			$expected = $this->reference(residentBsn: $identity['residentBsn'], relativeBsn: (string)$relativeBsn, secret: $identity['secret']);
			if (hash_equals($expected, $identity['reference']) === true) {
				return (string)$relativeBsn;
			}
		}

		return null;
	}//end relativeWithReference()

	/**
	 * The minimised answer rows for the relatives the second call returned.
	 *
	 * @param BrpResidentScope    $resident The resident's BSN (keys the references), address
	 *                                      object id, and whether only relatives there count.
	 * @param array<string,mixed> $calls    The calls (`familyCalls()`): the `relatives` as the BRP
	 *                                      answered and `relationOf`, BSN => relation of those asked.
	 * @param string              $secret   The instance secret that keys the references.
	 *
	 * @return array<int,array{reference: string, name: string, relation: string, birthYear: int|null, sameAddress: bool}>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function results(BrpResidentScope $resident, array $calls, string $secret): array {
		$results = [];
		foreach ($this->livingRelatives(relatives: $calls['relatives'], relationOf: $calls['relationOf']) as $relative) {
			$relativeBsn = (new BrpPersonFacts())->bsnOf(person: $relative);
			$sameAddress = (new BrpPersonFacts())->livesAt(person: $relative, address: $resident->address);
			if ($resident->sameAddressOnly === true && $sameAddress === false) {
				continue;
			}

			$reference = $this->reference(residentBsn: $resident->bsn, relativeBsn: $relativeBsn, secret: $secret);
			$facts     = ['reference' => $reference, 'relation' => $calls['relationOf'][$relativeBsn], 'sameAddress' => $sameAddress];
			$results[] = $this->familyRow(person: $relative, facts: $facts);
		}//end foreach

		return $results;
	}//end results()

	/**
	 * The reference of one relative: HMAC-SHA256 over resident and relative, truncated (design D3).
	 *
	 * @param string $residentBsn The resident's BSN.
	 * @param string $relativeBsn The relative's BSN.
	 * @param string $secret      The instance secret.
	 *
	 * @return string 32 hex characters.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function reference(string $residentBsn, string $relativeBsn, string $secret): string {
		return (new BrpFamilyReferenceKey(secret: $secret))->referenceFor(residentBsn: $residentBsn, relativeBsn: $relativeBsn);
	}//end reference()

	/**
	 * The relatives the second call returned that were asked for and are alive.
	 *
	 * @param array<int,array<string,mixed>> $relatives  The relatives as the BRP answered.
	 * @param array<string,string>           $relationOf BSN => relation, of the relatives asked.
	 *
	 * @return array<int,array<string,mixed>> The asked, living relatives, in answer order.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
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
	 * The current partners and the children of a resident, by relation.
	 *
	 * A partner whose partnership has ended (`ontbindingHuwelijkPartnerschap`
	 * holds anything) is left out.
	 *
	 * @param array<string,mixed> $resident The resident as the BRP answered.
	 *
	 * @return array{partner: array<int,array<string,mixed>>, child: array<int,array<string,mixed>>}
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
	 * One minimised answer row: never a BSN, a full birth date or an address.
	 *
	 * @param array<string,mixed> $person The relative as the BRP answered.
	 * @param array<string,mixed> $facts  The relative's `reference`, `relation` and `sameAddress`.
	 *
	 * @return array{reference: string, name: string, relation: string, birthYear: int|null, sameAddress: bool}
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
}//end class
