<?php

/**
 * ShareFields: the object properties a federated share serves, when it names them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * @link https://conduction.nl
 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use InvalidArgumentException;
use OCA\OpenRegister\Db\FederatedShare;

/**
 * The field list of a share, and the object it lets through.
 *
 * A share that names fields serves those properties and the object's `@self`
 * identity, nothing else. A share without a list serves every property, as
 * before. Only a read-only share may name fields: a peer that cannot see a
 * property should not be able to change the object it belongs to.
 *
 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
 */
final class ShareFields {

	/**
	 * Top-level keys of a rendered object that are always served: its identity.
	 *
	 * @var list<string>
	 */
	private const ALWAYS = ['@self', 'id'];

	/**
	 * The field list a share is made with, from what the sender asked for.
	 *
	 * @param mixed  $requested   A list of property names, or null/empty for every property.
	 * @param string $permissions The share's permissions (`read` or `read-write`).
	 *
	 * @return list<string>|null The names, deduplicated, or null for every property.
	 *
	 * @throws InvalidArgumentException When it is not a list of names, or the share may write.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	public static function declared(mixed $requested, string $permissions): ?array {
		if (in_array($requested, [null, [], ''], true) === true) {
			return null;
		}

		if (self::isNameList(requested: $requested) === false) {
			throw new InvalidArgumentException('The fields of a share must be a list of property names');
		}

		if ($permissions !== 'read') {
			throw new InvalidArgumentException('A share that names its fields must be read-only');
		}

		return array_values(array_unique($requested));
	}//end declared()

	/**
	 * Whether a request is a list of non-empty property names.
	 *
	 * @param mixed $requested The requested field list.
	 *
	 * @return bool True for a list of names.
	 *
	 * @phpstan-assert-if-true list<string> $requested
	 */
	private static function isNameList(mixed $requested): bool {
		if (is_array($requested) === false || array_is_list($requested) === false) {
			return false;
		}

		return count(array_filter($requested, static fn (mixed $name): bool => self::isName(name: $name))) === count($requested);
	}//end isNameList()

	/**
	 * Whether a value is a non-empty property name.
	 *
	 * @param mixed $name The value.
	 *
	 * @return bool True for a name.
	 */
	private static function isName(mixed $name): bool {
		return is_string($name) === true && trim($name) !== '';
	}//end isName()

	/**
	 * The first named field the schema does not define, or null when it defines them all.
	 *
	 * @param list<string>         $fields     The share's field list.
	 * @param array<string, mixed> $properties The schema's properties, by name.
	 *
	 * @return string|null The unknown field.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	public static function unknown(array $fields, array $properties): ?string {
		foreach ($fields as $name) {
			if (array_key_exists($name, $properties) === false) {
				return $name;
			}
		}

		return null;
	}//end unknown()

	/**
	 * The field list of a stored share, or null when it serves every property.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return list<string>|null The names.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	public static function of(FederatedShare $share): ?array {
		$stored = $share->getFields();
		if (is_array($stored) === false || $stored === []) {
			return null;
		}

		return array_values(array_filter($stored, 'is_string'));
	}//end of()

	/**
	 * An object as a share serves it: only the named properties and its identity.
	 *
	 * @param array<string, mixed> $rendered The rendered object.
	 * @param list<string>|null    $fields   The share's field list, or null for every property.
	 *
	 * @return array<string, mixed> The object, narrowed.
	 *
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	public static function shape(array $rendered, ?array $fields): array {
		if ($fields === null) {
			return $rendered;
		}

		$keep = array_flip(array_merge(self::ALWAYS, $fields));

		return array_intersect_key($rendered, $keep);
	}//end shape()
}//end class
