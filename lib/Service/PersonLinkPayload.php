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

use DateTime;
use Exception;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\Schema\VocabularyEntries;
use Throwable;

/**
 * Reads a person-link payload: the role it names, checked against the
 * schema's `linkRoles` when it declares any, and the validity period and
 * note it carries.
 *
 * Built by {@see PersonLinkService}; it never stores anything.
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
 */
final class PersonLinkPayload {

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
	public function roleVocabulary(?int $schemaId): array {
		if ($schemaId === null) {
			return [];
		}

		try {
			$schema = $this->schemas->find($schemaId);
		} catch (Throwable) {
			return [];
		}

		return (new VocabularyEntries())->configuredVocabulary(configuration: $schema->getConfiguration(), config: 'linkRoles');
	}//end roleVocabulary()

	/**
	 * The role a payload names, trimmed, null when empty.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return string|null The role.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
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
	 * @param int|null $schemaId The schema id.
	 * @param string|null $role The role.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the allowed keys.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-schema-declares-the-roles-its-objects-carry
	 */
	public function assertRoleAllowed(?int $schemaId, ?string $role): void {
		$vocabulary = $this->roleVocabulary(schemaId: $schemaId);
		if ($role === null) {
			return;
		}

		$this->assertRoleInVocabulary(vocabulary: $vocabulary, role: $role);
	}//end assertRoleAllowed()

	/**
	 * Refuse a role a non-empty vocabulary does not name.
	 *
	 * @param array<int, array{key: string, label: string, description?: string}> $vocabulary The schema's roles.
	 * @param string $role The role.
	 *
	 * @return void
	 *
	 * @throws Exception 400 naming the allowed keys.
	 */
	private function assertRoleInVocabulary(array $vocabulary, string $role): void {
		if ($vocabulary === []) {
			return;
		}

		$keys = array_map(static fn (array $entry): string => $entry['key'], $vocabulary);
		if (in_array($role, $keys, true) === true) {
			return;
		}

		throw new Exception('Role "' . $role . '" is not one of: ' . implode(', ', $keys), 400);
	}//end assertRoleInVocabulary()

	/**
	 * Set validity and note from a payload; a key absent is left alone, null or '' clears.
	 *
	 * @param ContactLink          $link    The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried any of the keys, so the link needs storing.
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-a-link-on-an-object-is-a-user-or-a-contact-in-a-role-for-a-period
	 */
	public function applyPeriodAndNote(ContactLink $link, array $payload): bool {
		$periodSet = $this->applyPeriod(link: $link, payload: $payload);
		$noteSet   = $this->applyNote(link: $link, payload: $payload);

		return ($periodSet === true || $noteSet === true);
	}//end applyPeriodAndNote()

	/**
	 * Set the validity dates a payload carries; null or '' clears one.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried either date.
	 */
	private function applyPeriod(ContactLink $link, array $payload): bool {
		$touched = false;
		foreach (['validFrom' => 'setValidFrom', 'validUntil' => 'setValidUntil'] as $key => $setter) {
			if (array_key_exists($key, $payload) === true) {
				$link->{$setter}(self::dateOrNull(value: $payload[$key]));
				$touched = true;
			}
		}

		return $touched;
	}//end applyPeriod()

	/**
	 * Set the note a payload carries, trimmed; null or '' clears it.
	 *
	 * @param ContactLink $link The link.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return bool Whether the payload carried a note.
	 */
	private function applyNote(ContactLink $link, array $payload): bool {
		if (array_key_exists('note', $payload) === false) {
			return false;
		}

		$note = trim((string)($payload['note'] ?? ''));
		$link->setNote(null);
		if ($note !== '') {
			$link->setNote($note);
		}

		return true;
	}//end applyNote()

	/**
	 * A date from a payload value, null when empty or unreadable.
	 *
	 * @param mixed $value A `Y-m-d` string, or anything DateTime reads.
	 *
	 * @return DateTime|null The date.
	 */
	private static function dateOrNull(mixed $value): ?DateTime {
		$text = trim((string)($value ?? ''));
		if ($text === '') {
			return null;
		}

		try {
			return new DateTime($text);
		} catch (Throwable) {
			return null;
		}
	}//end dateOrNull()
}//end class
