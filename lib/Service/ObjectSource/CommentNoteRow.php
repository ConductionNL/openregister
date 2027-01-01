<?php

/**
 * CommentNoteRow — one `nc-note` row from a comment and the object it is on.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Projects a comment row onto the note row CommentNoteObjectSourceProvider serves.
 *
 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
 */
final class CommentNoteRow {

	/**
	 * One note row from its comment and the object it is on.
	 *
	 * @param array<string, mixed> $comment The comment row.
	 * @param object|null          $object  The noted object, or null when not found.
	 *
	 * @return array<string, mixed> The note row.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-a-persons-own-notes-on-objects-as-a-read-only-source
	 */
	public function project(array $comment, ?object $object): array {
		return [
			'id' => (string)$comment['id'],
			'message' => (string)($comment['message'] ?? ''),
			'objectId' => (string)($comment['object_id'] ?? ''),
			'objectTitle' => (string)($object?->getName() ?? ''),
			...self::placement(object: $object),
			'created' => self::moment(value: ($comment['creation_timestamp'] ?? null)),
		];
	}//end project()

	/**
	 * The register and schema ids of the noted object; both null unless both are numeric.
	 *
	 * @param object|null $object The noted object, or null when not found.
	 *
	 * @return array{registerId:int|null,schemaId:int|null} The ids.
	 */
	private static function placement(?object $object): array {
		if (is_numeric($object?->getRegister()) === true && is_numeric($object->getSchema()) === true) {
			return ['registerId' => (int)$object->getRegister(), 'schemaId' => (int)$object->getSchema()];
		}

		return ['registerId' => null, 'schemaId' => null];
	}//end placement()

	/**
	 * A stored comment timestamp (UTC, as the comments table keeps it) as ISO-8601.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return string|null The ISO-8601 moment, or null when there is none.
	 */
	private static function moment(mixed $value): string|null {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable($value, new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM);
		} catch (Throwable $e) {
			return null;
		}
	}//end moment()
}//end class
