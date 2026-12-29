<?php

/**
 * OpenRegister GraphQLObjectArray
 *
 * An object as GraphQL returns it: its data, with its uuid, register, schema,
 * owner and its created and updated times (as ATOM strings) added as `_`
 * metadata fields. GraphQLResolver uses it for every object it returns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\GraphQL;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Turns an object into its GraphQL output array.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
final class GraphQLObjectArray {

	/**
	 * Convert an ObjectEntity to an array for GraphQL output.
	 *
	 * @param ObjectEntity $object The object entity
	 *
	 * @return array<string, mixed> The array representation
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function of(ObjectEntity $object): array {
		$data = $object->getObject();

		// Add metadata fields.
		$data['_uuid'] = $object->getUuid();
		$data['_register'] = $object->getRegister();
		$data['_schema'] = $object->getSchema();

		$created = $object->getCreated();
		$data['_created'] = $this->formatDateOrPassthrough(value: $created);

		$updated = $object->getUpdated();
		$data['_updated'] = $this->formatDateOrPassthrough(value: $updated);

		$data['_owner'] = $object->getOwner();

		return $data;
	}//end of()

	/**
	 * Format a DateTimeInterface as ATOM, or pass through unchanged.
	 *
	 * @param mixed $value The value to format.
	 *
	 * @return mixed The ATOM-formatted string or the original value.
	 */
	private function formatDateOrPassthrough(mixed $value): mixed {
		if ($value instanceof \DateTimeInterface === true) {
			return $value->format(\DateTimeInterface::ATOM);
		}

		return $value;
	}//end formatDateOrPassthrough()
}//end class
