<?php

/**
 * GraphQL record row.
 *
 * Turns an object record into the row GraphQL answers: its data plus the
 * `_uuid`, `_register`, `_schema`, `_created`, `_updated` and `_owner` metadata.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\GraphQL
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\GraphQL;

use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The GraphQL output row of one object record.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 */
final class GraphQLRecordRow {

	/**
	 * Convert an ObjectEntity to an array for GraphQL output.
	 *
	 * @param ObjectEntity $object The object entity
	 *
	 * @return array<string, mixed> The array representation
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function toArray(ObjectEntity $object): array {
		$data = $object->getObject();

		// Add metadata fields.
		$data['_uuid'] = $object->getUuid();
		$data['_register'] = $object->getRegister();
		$data['_schema'] = $object->getSchema();
		$data['_created'] = $this->formatDateOrPassthrough(value: $object->getCreated());
		$data['_updated'] = $this->formatDateOrPassthrough(value: $object->getUpdated());
		$data['_owner'] = $object->getOwner();

		return $data;
	}//end toArray()

	/**
	 * Format a DateTimeInterface as ATOM, or pass through unchanged.
	 *
	 * @param mixed $value The value to format.
	 *
	 * @return mixed The ATOM-formatted string or the original value.
	 */
	private function formatDateOrPassthrough(mixed $value): mixed {
		if ($value instanceof DateTimeInterface === true) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end formatDateOrPassthrough()
}//end class
