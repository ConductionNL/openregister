<?php

/**
 * MailObjectBinding: the object an outgoing mail is sent from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The object, its register and schema, and who sends: enough to write the
 * outbound email link of a sent mail.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
final class MailObjectBinding {

	/**
	 * Constructor.
	 *
	 * @param string   $objectUuid The object's uuid.
	 * @param int      $registerId The object's register.
	 * @param int|null $schemaId   The object's schema, when known.
	 * @param string   $linkedBy   Who the link is recorded for: the acting user.
	 */
	public function __construct(
		public readonly string $objectUuid,
		public readonly int $registerId,
		public readonly ?int $schemaId,
		public readonly string $linkedBy,
	) {
	}//end __construct()

	/**
	 * The binding of a serialised object, or null when it names no uuid or register.
	 *
	 * @param array<string, mixed> $json     The object as serialised, with its `@self`.
	 * @param string               $linkedBy The acting user.
	 *
	 * @return self|null The binding.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public static function fromObjectJson(array $json, string $linkedBy): ?self {
		$self = self::selfBlock(json: $json);
		$uuid = self::uuidOf(json: $json, self: $self);
		$register = self::positiveId(value: ($self['register'] ?? null));
		if (self::isNonEmptyString(value: $uuid) === false || $register === null || $linkedBy === '') {
			return null;
		}

		return new self(objectUuid: $uuid, registerId: $register, schemaId: self::positiveId(value: ($self['schema'] ?? null)), linkedBy: $linkedBy);
	}//end fromObjectJson()

	/**
	 * The object's uuid: its `uuid`, else the `@self` id, else its `id`; null when none is set.
	 *
	 * @param array<string, mixed> $json The object as JSON.
	 * @param array<string, mixed> $self The object's `@self` block.
	 *
	 * @return mixed The uuid as stored; the caller accepts only a non-empty string.
	 */
	private static function uuidOf(array $json, array $self): mixed {
		return ($json['uuid'] ?? ($self['id'] ?? ($json['id'] ?? null)));
	}//end uuidOf()

	/**
	 * The `@self` block of an object's JSON, or an empty one when it is missing or not an array.
	 *
	 * @param array<string, mixed> $json The object as JSON.
	 *
	 * @return array<string, mixed> The block.
	 */
	private static function selfBlock(array $json): array {
		$self = ($json['@self'] ?? []);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfBlock()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNonEmptyString()

	/**
	 * A positive integer id from an int or a digit string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The id.
	 */
	private static function positiveId(mixed $value): int|null {
		if (is_int($value) === true && $value > 0) {
			return $value;
		}

		if (is_string($value) === true && preg_match('/^[1-9]\d*$/', $value) === 1) {
			return (int) $value;
		}

		return null;
	}//end positiveId()
}//end class
