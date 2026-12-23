<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;
use Throwable;

/**
 * The roles a person can hold on an object: the schema's `linkRoles` vocabulary and the check against it.
 *
 * @spec openspec/specs/people-on-objects/spec.md
 */
final class PersonLinkRoles {
	/**
	 * @param SchemaMapperInterface $schemas The schemas, for the role vocabulary.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The roles a person can hold on an object of the schema, [] when it declares none.
	 *
	 * @param int|null $schemaId The schema id.
	 *
	 * @return array<int, array{key: string, label: string, description?: string}> The vocabulary.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function vocabulary(?int $schemaId): array {
		if ($schemaId === null) {
			return [];
		}

		try {
			$schema = $this->schemas->find($schemaId);
		} catch (Throwable) {
			return [];
		}

		return (new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'linkRoles');
	}//end vocabulary()

	/**
	 * The role a payload names, trimmed, null when empty.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return string|null The role.
	 */
	public function roleOf(array $payload): ?string {
		$role = trim((string)($payload['role'] ?? ''));
		if ($role === '') {
			return null;
		}

		return $role;
	}//end roleOf()

	/**
	 * Refuse a role the schema's vocabulary does not name; a schema without one accepts any.
	 *
	 * @param int|null    $schemaId The schema id.
	 * @param string|null $role     The role.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the allowed keys.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function assertAllowed(?int $schemaId, ?string $role): void {
		$vocabulary = $this->vocabulary(schemaId: $schemaId);
		if ($role === null || $vocabulary === []) {
			return;
		}

		$keys = array_map(static fn (array $entry): string => $entry['key'], $vocabulary);
		if (in_array($role, $keys, true) === true) {
			return;
		}

		throw new Exception('Role "' . $role . '" is not one of: ' . implode(', ', $keys), 400);
	}//end assertAllowed()
}//end class
