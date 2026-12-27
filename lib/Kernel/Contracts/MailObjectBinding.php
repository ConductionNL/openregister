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
		$self = self::selfOf(json: $json);
		$uuid = self::uuidOf(json: $json, self: $self);
		$register = self::positiveId(value: ($self['register'] ?? null));
		if ($uuid === '' || $register === null || $linkedBy === '') {
			return null;
		}

		return new self(objectUuid: $uuid, registerId: $register, schemaId: self::positiveId(value: ($self['schema'] ?? null)), linkedBy: $linkedBy);
	}//end fromObjectJson()

	/**
	 * The object's `@self` block, or an empty one when it is missing or not an array.
	 *
	 * @param array<string, mixed> $json The object as serialised.
	 *
	 * @return array<string, mixed>
	 */
	private static function selfOf(array $json): array {
		$self = ($json['@self'] ?? []);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfOf()

	/**
	 * The object's uuid: its `uuid`, else `@self.id`, else `id`; '' when that is not a string.
	 *
	 * @param array<string, mixed> $json The object as serialised.
	 * @param array<string, mixed> $self Its `@self` block.
	 *
	 * @return string
	 */
	private static function uuidOf(array $json, array $self): string {
		$uuid = ($json['uuid'] ?? ($self['id'] ?? ($json['id'] ?? null)));
		if (is_string($uuid) === false) {
			return '';
		}

		return $uuid;
	}//end uuidOf()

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
