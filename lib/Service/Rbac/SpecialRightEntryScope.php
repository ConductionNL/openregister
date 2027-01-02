<?php

/**
 * Whether one special-right entry reaches a record's register and schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The scope of one entry of an organisation's special right.
 *
 * A plain group entry reaches every record. A narrowed entry (an object with
 * `register` and/or `schemas`) reaches only a record whose register and
 * schema it names, by id, slug or uuid. A register or schema that cannot be
 * loaded is logged and matches nothing, so a narrowed entry then admits nobody.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
class SpecialRightEntryScope {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Loads a record's register, without the caller's own rules.
	 * @param SchemaMapperInterface   $schemas   Loads a record's schema, without the caller's own rules.
	 * @param LoggerInterface         $logger    Logs a register or schema that cannot be loaded.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether one entry reaches this record: a plain group reaches every record, a narrowed one only its register and schemas.
	 *
	 * @param mixed        $entry  The entry as stored.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function covers(mixed $entry, ObjectEntity $object): bool {
		if (is_array($entry) === false) {
			return true;
		}

		return $this->registerCovers(entry: $entry, object: $object) === true
			&& $this->schemasCover(entry: $entry, object: $object) === true;
	}//end covers()

	/**
	 * Whether a narrowed entry's register, when it names one, is the record's register.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry names no register or names this one.
	 */
	private function registerCovers(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('register', $entry) === false) {
			return true;
		}

		return $this->names(wanted: [$entry['register']], names: $this->namesOf(
			id: (string)$object->getRegister(),
			load: fn (string $id): Register => $this->registers->find(id: $id, _rbac: false, _multitenancy: false)
		));
	}//end registerCovers()

	/**
	 * Whether a narrowed entry's schema list, when it has one, names the record's schema.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry has no schema list or it names this schema; false for a list that is not a list.
	 */
	private function schemasCover(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('schemas', $entry) === false) {
			return true;
		}

		if (is_array($entry['schemas']) === false) {
			return false;
		}

		return $this->names(wanted: $entry['schemas'], names: $this->namesOf(
			id: (string)$object->getSchema(),
			load: fn (string $id): Schema => $this->schemas->find(id: $id, _rbac: false, _multitenancy: false)
		));
	}//end schemasCover()

	/**
	 * Whether one of the wanted references is among the names a record answers to.
	 *
	 * @param array<int|string, mixed> $wanted The references an entry lists.
	 * @param string[] $names The slug, uuid and id of the record's register or schema.
	 *
	 * @return bool True on a match. An empty list on either side matches nothing.
	 */
	private function names(array $wanted, array $names): bool {
		foreach ($wanted as $reference) {
			if ($this->isReference(reference: $reference) === true
				&& in_array(needle: (string)$reference, haystack: $names, strict: true) === true
			) {
				return true;
			}
		}

		return false;
	}//end names()

	/**
	 * Whether a listed value can name a register or schema: a non-empty string or an int.
	 *
	 * @param mixed $reference The value an entry lists.
	 *
	 * @return bool True when it can.
	 */
	private function isReference(mixed $reference): bool {
		return (is_string($reference) === true && $reference !== '') || is_int($reference) === true;
	}//end isReference()

	/**
	 * The id, slug and uuid a record's register or schema answers to.
	 *
	 * @param string $id The id the record carries.
	 * @param callable(string): (Register|Schema) $load Loads it, without the caller's own rules.
	 *
	 * @return string[] The names, empty when it cannot be loaded.
	 */
	private function namesOf(string $id, callable $load): array {
		if ($id === '') {
			return [];
		}

		$entity = $this->loadedOrNull(id: $id, load: $load);
		if ($entity === null) {
			return [];
		}

		return array_values(
			array_filter(
				[$id, (string)$entity->getSlug(), (string)$entity->getUuid()],
				static fn (string $name): bool => $name !== ''
			)
		);
	}//end namesOf()

	/**
	 * The register or schema a record names, or null (logged) when it cannot be loaded.
	 *
	 * @param string                              $id   The id the record carries.
	 * @param callable(string): (Register|Schema) $load Loads it, without the caller's own rules.
	 *
	 * @return Register|Schema|null The entity.
	 */
	private function loadedOrNull(string $id, callable $load): Register|Schema|null {
		try {
			return $load($id);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[OrganisationSpecialRights] Could not load the register or schema of a record; a narrowed entry admits nobody',
				context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id, 'error' => $e->getMessage()]
			);

			return null;
		}
	}//end loadedOrNull()
}//end class
