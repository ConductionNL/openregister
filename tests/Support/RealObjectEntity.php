<?php

/**
 * Build a real ObjectEntity from the array its jsonSerialize() would give.
 *
 * Tests used to mock ObjectEntity and stub jsonSerialize() with a fixture
 * array. A real entity built from that array serialises to the same data and
 * the same `@self` identity, plus the metadata keys every real object carries,
 * so the code under test reads what it reads in production.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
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

namespace OCA\OpenRegister\Tests\Support;

use OCA\OpenRegister\Db\ObjectEntity;

final class RealObjectEntity {

	/**
	 * The `@self` keys copied onto the entity through their string setters.
	 */
	private const SELF_FIELDS = [
		'slug', 'name', 'description', 'summary', 'image', 'uri', 'version',
		'register', 'schema', 'owner', 'organisation', 'folder', 'application',
	];

	/**
	 * A real entity whose data is the array without `@self`, and whose uuid and
	 * metadata come from `@self` (the uuid from `@self.id`, else a top-level `id`).
	 *
	 * @param array<string, mixed> $serialised The array jsonSerialize() should give.
	 *
	 * @return ObjectEntity
	 */
	public static function fromSerialised(array $serialised): ObjectEntity {
		$self = $serialised['@self'] ?? [];
		unset($serialised['@self']);

		$entity = new ObjectEntity();
		$uuid = $self['id'] ?? ($serialised['id'] ?? null);
		if (is_scalar($uuid) === true) {
			$entity->setUuid((string) $uuid);
		}

		foreach (self::SELF_FIELDS as $field) {
			if (is_scalar($self[$field] ?? null) === true) {
				$entity->{'set' . ucfirst($field)}((string) $self[$field]);
			}
		}

		$entity->setObject($serialised);

		return $entity;
	}//end fromSerialised()
}//end class
