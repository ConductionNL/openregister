<?php

/**
 * One party relationship record, read through its schema's declaration.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * The two ends, the type and the period of one relationship record.
 *
 * THE PERIOD IS THE GRANT'S PERIOD (design D-2). A relationship is current on
 * a day when its start is on or before that day and its end on or after it; a
 * missing bound is open. An ended relationship and a future-dated one are not
 * current, and an unreadable date makes the record not current at all: a
 * grant whose period cannot be read must not be read as one without a period.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
 */
final class PartyRelationship {

	/**
	 * The relationship type.
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * First day, `Y-m-d`, or null for an open start.
	 *
	 * @var string|null
	 */
	public readonly ?string $start;

	/**
	 * Last day, `Y-m-d`, or null for an open end.
	 *
	 * @var string|null
	 */
	public readonly ?string $end;

	/**
	 * Constructor.
	 *
	 * @param string            $uuid  The relationship record.
	 * @param string            $from  The party that receives the access.
	 * @param string            $to    The party whose records it reaches.
	 * @param RelationshipTerms $terms The relationship type and its first and last day.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $from,
		public readonly string $to,
		RelationshipTerms $terms,
	) {
		$this->type  = $terms->type;
		$this->start = $terms->start;
		$this->end   = $terms->end;
	}//end __construct()

	/**
	 * The relationship a record's data holds, or null when it is not a usable one.
	 *
	 * Null for a record without both ends or a type, and for one whose start or
	 * end is present but not a date: both fail closed.
	 *
	 * @param string                       $uuid        The record's uuid.
	 * @param array<string, mixed>         $data        The record's data.
	 * @param RelationshipGrantDeclaration $declaration Where the record keeps its fields.
	 *
	 * @return self|null The relationship.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public static function fromData(string $uuid, array $data, RelationshipGrantDeclaration $declaration): self|null {
		$fields  = $declaration->fields;
		$parties = self::parties(data: $data, fields: $fields);
		if ($parties === null) {
			return null;
		}

		[$from, $to, $type] = $parties;

		$days = self::days(data: $data, fields: $fields);
		if ($days === null) {
			return null;
		}

		return new self(uuid: $uuid, from: $from, to: $to, terms: new RelationshipTerms(type: $type, start: $days[0], end: $days[1]));
	}//end fromData()

	/**
	 * The start and end day of a relationship, or null when either is malformed.
	 *
	 * @param array<string, mixed>  $data   The relationship object's data.
	 * @param array<string, string> $fields The declared field names.
	 *
	 * @return array{0: string|null, 1: string|null}|null The start and the end, each a day or null when unset.
	 */
	private static function days(array $data, array $fields): ?array {
		$start = self::day(value: ($data[$fields['start']] ?? null));
		$end   = self::day(value: ($data[$fields['end']] ?? null));
		if ($start === false || $end === false) {
			return null;
		}

		return [$start, $end];
	}//end days()

	/**
	 * The two parties and the type a record names, or null when one of them is missing.
	 *
	 * @param array<string, mixed> $data   The record's data.
	 * @param array<string, mixed> $fields Where the record keeps its fields.
	 *
	 * @return array{0: mixed, 1: mixed, 2: string}|null The from party, the to party and the trimmed type.
	 */
	private static function parties(array $data, array $fields): array|null {
		$from = self::reference(value: ($data[$fields['from']] ?? null));
		$to   = self::reference(value: ($data[$fields['to']] ?? null));
		$type = self::typeOf(value: ($data[$fields['type']] ?? null));
		if ($from === null || $to === null || $type === null) {
			return null;
		}

		return [$from, $to, $type];
	}//end parties()

	/**
	 * The relationship type, trimmed, or null when it is not a non-empty string.
	 *
	 * @param mixed $value The type as the record holds it.
	 *
	 * @return string|null The type, or null.
	 */
	private static function typeOf(mixed $value): string|null {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end typeOf()

	/**
	 * Whether the relationship runs on this day.
	 *
	 * @param DateTimeInterface $now The moment of evaluation.
	 *
	 * @return bool True when the day lies inside the period.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function isCurrentOn(DateTimeInterface $now): bool {
		$day = $now->format('Y-m-d');
		if ($this->start !== null && $this->start > $day) {
			return false;
		}

		return $this->end === null || $this->end >= $day;
	}//end isCurrentOn()

	/**
	 * The provenance of a grant this relationship carries.
	 *
	 * @param string $schemaId The relationship schema.
	 *
	 * @return array<string, mixed> The relationship as the scopes read names it.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	public function provenance(string $schemaId): array {
		return [
			'uuid' => $this->uuid,
			'schema' => $schemaId,
			'type' => $this->type,
			'from' => $this->from,
			'to' => $this->to,
			'validFrom' => $this->start,
			'validUntil' => $this->end,
		];
	}//end provenance()

	/**
	 * A party reference as a uuid: a string, or an object carrying `uuid` or `id`.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return string|null The reference, or null when there is none.
	 */
	private static function reference(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['uuid'] ?? $value['id'] ?? null);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end reference()

	/**
	 * A stored date as `Y-m-d`; null when absent, false when present and unreadable.
	 *
	 * @param mixed $value The stored date.
	 *
	 * @return string|false|null The day.
	 */
	private static function day(mixed $value): string|false|null {
		if ($value === null || $value === '') {
			return null;
		}

		if (is_string($value) === false) {
			return false;
		}

		try {
			return (new DateTimeImmutable(trim($value)))->format('Y-m-d');
		} catch (Throwable $e) {
			return false;
		}
	}//end day()
}//end class
