<?php

/**
 * BrpMockRegister — the persons of the seeded mock BRP register, in the
 * HaalCentraal Personen shape.
 *
 * The mock BRP register (`lib/Settings/brp_register.json`, register `brp`,
 * schema `ingeschreven-persoon`) holds flat person objects. A canned
 * `mockResponse` on a source answers one fixed body whatever is asked, which
 * cannot serve a family lookup: it asks the resident first, then the relatives
 * the resident names. This reader answers each asked BSN from the register and
 * shapes the object the way HaalCentraal answers, so the provider's own
 * filters, references and minimisation run unchanged on it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-11-30-brp-family-members-lookup/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Container\ContainerInterface;

/**
 * Reads persons by BSN from the mock BRP register (design D4).
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */
class BrpMockRegister {

	/**
	 * The mock register's slug.
	 */
	public const REGISTER = 'brp';

	/**
	 * The mock person schema's slug.
	 */
	public const SCHEMA = 'ingeschreven-persoon';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the object service on first use, so
	 *                                      constructing the provider never builds it.
	 */
	public function __construct(
		private ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The persons with these BSNs, in the HaalCentraal shape; an unknown BSN is left out.
	 *
	 * @param array<int,string> $bsns The BSNs asked.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function persons(array $bsns): array {
		$persons = [];
		foreach (array_values(array_unique(array_map('strval', $bsns))) as $bsn) {
			$object = $this->objectFor(bsn: $bsn);
			if ($object !== null) {
				$persons[] = self::haalCentraalShape(person: $object);
			}
		}

		return $persons;
	}//end persons()

	/**
	 * A flat mock person in the HaalCentraal Personen shape.
	 *
	 * @param array<string,mixed> $person The mock object's data.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public static function haalCentraalShape(array $person): array {
		$shaped = [
			'burgerservicenummer' => (string)($person['burgerservicenummer'] ?? ''),
			'naam' => self::naamShape(person: $person),
			'verblijfplaats' => self::placeShape(place: ($person['verblijfplaats'] ?? [])),
			'partners' => array_values(array_filter((array)($person['partners'] ?? []), 'is_array')),
			'kinderen' => array_values(array_filter((array)($person['kinderen'] ?? []), 'is_array')),
		];

		return self::withBirthAndDeath(shaped: $shaped, person: $person);
	}//end haalCentraalShape()

	/**
	 * A person's name parts that are set, in the Haal Centraal `naam` shape.
	 *
	 * @param array<string,mixed> $person The flat mock person.
	 *
	 * @return array<string,string>
	 */
	private static function naamShape(array $person): array {
		return array_filter(
			[
				'voornamen' => ($person['voornamen'] ?? null),
				'voorvoegsel' => ($person['voorvoegsel'] ?? null),
				'geslachtsnaam' => ($person['geslachtsnaam'] ?? null),
			],
			static fn ($value): bool => is_string($value) === true && $value !== ''
		);
	}//end naamShape()

	/**
	 * The shaped person with its birth date and death, when the mock person has them.
	 *
	 * @param array<string,mixed> $shaped The shaped person so far.
	 * @param array<string,mixed> $person The flat mock person.
	 *
	 * @return array<string,mixed>
	 */
	private static function withBirthAndDeath(array $shaped, array $person): array {
		$birth = ($person['geboortedatum'] ?? null);
		if (is_string($birth) === true && $birth !== '') {
			$shaped['geboorte'] = ['datum' => ['datum' => $birth]];
		}

		if (empty($person['overlijden']) === false) {
			$shaped['overlijden'] = $person['overlijden'];
		}

		return $shaped;
	}//end withBirthAndDeath()

	/**
	 * A flat mock address with the HaalCentraal `verblijfadres` beside it.
	 *
	 * The mock rows hold `straat`, `huisnummer`, `postcode` and `woonplaats`
	 * at the top of `verblijfplaats`; HaalCentraal answers them under
	 * `verblijfadres` (`officieleStraatnaam`, `korteStraatnaam`, ...). The
	 * flat keys stay, so the address object id is read where it always was.
	 *
	 * @param mixed $place The mock `verblijfplaats`.
	 *
	 * @return array<string,mixed>
	 */
	private static function placeShape(mixed $place): array {
		if (is_array($place) === false) {
			return [];
		}

		if (isset($place['verblijfadres']) === true || isset($place['straat']) === false) {
			return $place;
		}

		$place['verblijfadres'] = self::verblijfadresOf(place: $place);

		return $place;
	}//end placeShape()

	/**
	 * The set address parts of a flat place, in the Haal Centraal `verblijfadres` shape.
	 *
	 * @param array<string,mixed> $place The flat place, with a street.
	 *
	 * @return array<string,mixed>
	 */
	private static function verblijfadresOf(array $place): array {
		return array_filter(
			[
				'officieleStraatnaam' => $place['straat'],
				'korteStraatnaam' => $place['straat'],
				'huisnummer' => ($place['huisnummer'] ?? null),
				'huisletter' => ($place['huisletter'] ?? null),
				'huisnummertoevoeging' => ($place['huisnummertoevoeging'] ?? null),
				'postcode' => ($place['postcode'] ?? null),
				'woonplaats' => ($place['woonplaats'] ?? null),
			],
			static fn ($value): bool => $value !== null && $value !== ''
		);
	}//end verblijfadresOf()

	/**
	 * The mock object of one BSN, or null.
	 *
	 * @param string $bsn The BSN.
	 *
	 * @return array<string,mixed>|null
	 */
	private function objectFor(string $bsn): array|null {
		if (trim($bsn) === '') {
			return null;
		}

		$found = $this->container->get(ObjectService::class)->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => self::SCHEMA, 'burgerservicenummer' => $bsn],
				'limit' => 1,
			],
			_rbac: false,
			_multitenancy: false
		);

		return self::matching(found: ($found['results'] ?? $found), bsn: $bsn);
	}//end objectFor()

	/**
	 * The data of the first found object whose BSN is the one asked for, or null.
	 *
	 * @param iterable<mixed> $found The found objects.
	 * @param string          $bsn   The BSN.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function matching(iterable $found, string $bsn): array|null {
		foreach ($found as $entity) {
			if ($entity instanceof ObjectEntity === true) {
				$data = $entity->getObject();
				if ((string)($data['burgerservicenummer'] ?? '') === $bsn) {
					return $data;
				}
			}
		}

		return null;
	}//end matching()
}//end class
