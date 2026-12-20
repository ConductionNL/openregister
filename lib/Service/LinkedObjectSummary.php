<?php

/**
 * LinkedObjectSummary
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The reverse-lookup row of a linked object: name, record number, description,
 * status, assignee and schema.
 *
 * Split out of LinkedEntityService, which scans the tables and adds the deep link.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class LinkedObjectSummary {
	/**
	 * A reverse-lookup result row for a linked object, with its record number and its
	 * description; the caller appends the owning app's detail route as `url`.
	 *
	 * @param Schema       $schema The object's schema
	 * @param ObjectEntity $object The linked object
	 *
	 * @return array The result row
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function row(Schema $schema, ObjectEntity $object): array {
		$registerId = (int)$object->getRegister();
		$schemaId = (int)$schema->getId();

		return [
			'entityType' => 'object',
			'uuid' => $object->getUuid(),
			'name' => $object->getName(),
			'identifier' => $this->recordNumber(object: $object),
			'description' => $this->objectDescription(schema: $schema, object: $object),
			'status' => $this->firstPlainValue(object: $object, fields: ['statusLabel', 'statusPublicLabel', 'statusName']),
			'assignee' => $this->firstPlainValue(object: $object, fields: ['assignee', 'handler']),
			'schema' => $schema->getTitle(),
			'schemaId' => $schemaId,
			'schemaIcon' => $schema->getIcon(),
			'register' => $registerId,
		];
	}//end row()

	/**
	 * The object's description: its own, else the field the schema names as its
	 * description (`objectDescriptionField`), or null.
	 *
	 * @param Schema       $schema The object's schema
	 * @param ObjectEntity $object The linked object
	 *
	 * @return string|null The description
	 */
	private function objectDescription(Schema $schema, ObjectEntity $object): ?string {
		$description = $object->getDescription();
		if (is_string($description) === true && $description !== '') {
			return $description;
		}

		$field = ($schema->getConfiguration()['objectDescriptionField'] ?? null);
		if (is_string($field) === false) {
			return null;
		}

		return $this->nonEmptyString(value: ($object->getObject()[$field] ?? null));
	}//end objectDescription()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value
	 *
	 * @return string|null The string, or null
	 */
	private function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()

	/**
	 * The object's record number: its `identifier`, `number` or `reference` field,
	 * the first that holds a plain value, or null.
	 *
	 * @param ObjectEntity $object The linked object
	 *
	 * @return string|null The record number
	 */
	private function recordNumber(ObjectEntity $object): ?string {
		return $this->firstPlainValue(object: $object, fields: ['identifier', 'number', 'reference']);
	}//end recordNumber()

	/**
	 * The first of these fields of the object that holds a plain value, or null.
	 *
	 * @param ObjectEntity  $object The linked object
	 * @param array<string> $fields The fields, in order
	 *
	 * @return string|null The value
	 */
	private function firstPlainValue(ObjectEntity $object, array $fields): ?string {
		$data = $object->getObject();
		foreach ($fields as $field) {
			$value = $this->plainValue(value: ($data[$field] ?? null));
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end firstPlainValue()

	/**
	 * A string or integer as a non-empty string, else null.
	 *
	 * @param mixed $value The value
	 *
	 * @return string|null The plain value, or null
	 */
	private function plainValue(mixed $value): ?string {
		if (is_string($value) === false && is_int($value) === false) {
			return null;
		}

		return $this->nonEmptyString(value: (string)$value);
	}//end plainValue()
}//end class
