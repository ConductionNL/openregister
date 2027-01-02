<?php

/**
 * CachedOrganisation: rebuilds an Organisation from the array the session cache holds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use DateTime;
use OCA\OpenRegister\Db\Organisation;

/**
 * An organisation restored from its cached fields.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class CachedOrganisation {

	/**
	 * The organisation setter for each plain cached field, in the order they are restored.
	 *
	 * @var array<string, string>
	 */
	private const SETTERS = [
		'id'          => 'setId',
		'uuid'        => 'setUuid',
		'name'        => 'setName',
		'description' => 'setDescription',
		'owner'       => 'setOwner',
		'users'       => 'setUsers',
	];

	/**
	 * Reconstruct an Organisation from cached data.
	 *
	 * @param array<string, mixed> $cachedData The cached organisation data.
	 *
	 * @return Organisation The reconstructed organisation.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function restore(array $cachedData): Organisation {
		$organisation = new Organisation();

		foreach (self::SETTERS as $key => $setter) {
			if (($cachedData[$key] ?? null) !== null) {
				$organisation->$setter($cachedData[$key]);
			}
		}

		$created = $this->dateTime(value: $cachedData['created'] ?? null);
		if ($created !== null) {
			$organisation->setCreated($created);
		}

		$updated = $this->dateTime(value: $cachedData['updated'] ?? null);
		if ($updated !== null) {
			$organisation->setUpdated($updated);
		}

		return $organisation;
	}//end restore()

	/**
	 * The session copy of an organisation: plain values, timestamps as `Y-m-d H:i:s` strings.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array<string, mixed> The copy, in the shape restore() reads.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function snapshot(Organisation $organisation): array {
		return [
			'id' => $organisation->getId(),
			'uuid' => $organisation->getUuid(),
			'name' => $organisation->getName(),
			'description' => $organisation->getDescription(),
			'owner' => $organisation->getOwner(),
			'users' => $organisation->getUsers(),
			'created' => $organisation->getCreated()?->format('Y-m-d H:i:s'),
			'updated' => $organisation->getUpdated()?->format('Y-m-d H:i:s'),
		];
	}//end snapshot()

	/**
	 * A cached timestamp as a DateTime: a string is parsed, a DateTime kept, anything else dropped.
	 *
	 * @param mixed $value The cached value.
	 *
	 * @return DateTime|null The timestamp, or null when there is none to set.
	 */
	private function dateTime(mixed $value): ?DateTime {
		if (is_string($value) === true) {
			return new DateTime($value);
		}

		if ($value instanceof DateTime) {
			return $value;
		}

		return null;
	}//end dateTime()
}//end class
