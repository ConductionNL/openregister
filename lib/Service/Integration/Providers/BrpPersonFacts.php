<?php

/**
 * BRP Person Facts
 *
 * Reads the facts the BRP provider needs from one person as the BRP answered:
 * BSN, address object, display name and birth year.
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

/**
 * Pure readers of a BRP person record.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
 */
final class BrpPersonFacts {

	/**
	 * A person's trimmed BSN, or ''.
	 *
	 * @param array<string,mixed> $person The person as the BRP answered.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function bsnOf(array $person): string {
		return trim((string)($person['burgerservicenummer'] ?? ''));
	}//end bsnOf()

	/**
	 * Whether a person lives at a known address object.
	 *
	 * @param array<string,mixed> $person  The person as the BRP answered.
	 * @param string              $address The address object id, or '' when unknown.
	 *
	 * @return bool False when the address is unknown.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function livesAt(array $person, string $address): bool {
		return $address !== '' && $this->addressObjectOf(person: $person) === $address;
	}//end livesAt()

	/**
	 * A person's address object id, or ''.
	 *
	 * @param array<string,mixed> $person The person as the BRP answered.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function addressObjectOf(array $person): string {
		$place = ($person['verblijfplaats'] ?? []);
		if (is_array($place) === false) {
			return '';
		}

		$identifier = ($place['adresseerbaarObjectIdentificatie'] ?? ($place['verblijfadres']['adresseerbaarObjectIdentificatie'] ?? ''));

		return trim((string)$identifier);
	}//end addressObjectOf()

	/**
	 * A person's display name: `naam.volledigeNaam`, else the name parts.
	 *
	 * @param array<string,mixed> $person The person as the BRP answered.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function displayName(array $person): string {
		$name = ($person['naam'] ?? []);
		if (is_array($name) === false) {
			return trim((string)$name);
		}

		$full = trim((string)($name['volledigeNaam'] ?? ''));
		if ($full !== '') {
			return $full;
		}

		$parts = [($name['voornamen'] ?? ''), ($name['voorvoegsel'] ?? ''), ($name['geslachtsnaam'] ?? '')];

		return trim(implode(' ', array_filter(array_map('strval', $parts), static fn (string $part): bool => trim($part) !== '')));
	}//end displayName()

	/**
	 * A person's birth year, from a full or a partial BRP date, or null.
	 *
	 * @param array<string,mixed> $person The person as the BRP answered.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md#requirement-the-brp-provider-answers-a-residents-partner-and-children-minimised-req-brp-fam-001
	 */
	public function birthYearOf(array $person): ?int {
		$date = ($person['geboorte']['datum'] ?? null);
		if (is_array($date) === true) {
			return $this->yearOfPartialDate(date: $date);
		}

		return $this->yearOfDateString(date: $date);
	}//end birthYearOf()

	/**
	 * The year of a BRP partial date: its `jaar`, else the year of its `datum`.
	 *
	 * @param array<string,mixed> $date The partial date.
	 *
	 * @return int|null
	 */
	private function yearOfPartialDate(array $date): ?int {
		if (isset($date['jaar']) === true && is_numeric($date['jaar']) === true) {
			return (int)$date['jaar'];
		}

		return $this->yearOfDateString(date: ($date['datum'] ?? null));
	}//end yearOfPartialDate()

	/**
	 * The year a date string starts with, or null.
	 *
	 * @param mixed $date The date value, a `YYYY...` string when usable.
	 *
	 * @return int|null
	 */
	private function yearOfDateString(mixed $date): ?int {
		if (is_string($date) === true && preg_match('/^(\d{4})/', $date, $match) === 1) {
			return (int)$match[1];
		}

		return null;
	}//end yearOfDateString()
}//end class
