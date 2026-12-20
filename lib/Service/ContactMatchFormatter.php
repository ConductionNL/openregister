<?php

/**
 * ContactMatchFormatter - one contact search result as a match
 *
 * Split out of ContactMatchingService: the uuid, register, schema, title and
 * scalar properties a match carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Turns a contact search result into a match.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class ContactMatchFormatter {
	/**
	 * Constructor.
	 *
	 * @param ContactMatchingMappers $mappers The schema and register mappers.
	 */
	public function __construct(
		private readonly ContactMatchingMappers $mappers,
	) {
	}//end __construct()

	/**
	 * Format a search result into a match array.
	 *
	 * @param array             $result The search result object
	 * @param ContactMatchQuery $query  The search, for the match type and confidence
	 *
	 * @return array The formatted match
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function format(array $result, ContactMatchQuery $query): array {
		// Extract schema info.
		$schemaInfo = $this->schemaInfo(result: $result);

		// Extract register info.
		$registerInfo = $this->registerInfo(result: $result);

		// Determine a title for the matched object.
		$title = $result['title'] ?? $result['naam'] ?? $result['name'] ?? $result['@self']['uuid'] ?? 'Unknown';

		return [
			'uuid' => $result['@self']['uuid'] ?? $result['uuid'] ?? '',
			'register' => $registerInfo,
			'schema' => $schemaInfo,
			'title' => $title,
			'matchType' => $query->matchType,
			'confidence' => $query->confidence(),
			'properties' => $this->scalarProperties(result: $result),
			'cached' => false,
		];
	}//end format()

	/**
	 * The id and title of the result's schema; none when it has no schema.
	 *
	 * @param array<string,mixed> $result The search result.
	 *
	 * @return array<string,mixed>
	 */
	private function schemaInfo(array $result): array {
		if (isset($result['@self']['schema']) === false) {
			return [];
		}

		$schemaId = (int)$result['@self']['schema'];
		try {
			$schema = $this->mappers->schemaMapper->find($schemaId);
			return [
				'id' => $schemaId,
				'title' => $schema->getTitle() ?? 'Unknown',
			];
		} catch (\Exception $e) {
			return ['id' => $schemaId, 'title' => 'Unknown'];
		}
	}//end schemaInfo()

	/**
	 * The id and title of the result's register; none when it has no register.
	 *
	 * @param array<string,mixed> $result The search result.
	 *
	 * @return array<string,mixed>
	 */
	private function registerInfo(array $result): array {
		if (isset($result['@self']['register']) === false) {
			return [];
		}

		$registerId = (int)$result['@self']['register'];
		try {
			$register = $this->mappers->registerMapper->find($registerId);
			return [
				'id' => $registerId,
				'title' => $register->getTitle() ?? 'Unknown',
			];
		} catch (\Exception $e) {
			return ['id' => $registerId, 'title' => 'Unknown'];
		}
	}//end registerInfo()

	/**
	 * The scalar properties of a result, without metadata (`@`/`_` prefixed) keys.
	 *
	 * @param array<string,mixed> $result The search result.
	 *
	 * @return array<string,mixed>
	 */
	private function scalarProperties(array $result): array {
		$properties = [];
		foreach ($result as $key => $value) {
			if (str_starts_with($key, '@') === true || str_starts_with($key, '_') === true) {
				continue;
			}

			if (is_scalar($value) === true) {
				$properties[$key] = $value;
			}
		}

		return $properties;
	}//end scalarProperties()
}//end class
