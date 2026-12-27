<?php

/**
 * OpenRegister ObjectEntityJson
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ObjectEntity;

use DateTimeInterface;
use OCA\OpenRegister\Db\EmptyJsonHydration;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The `@self` form of an object, in its fixed key order: identity, ownership,
 * then lifecycle; and the transient fields the render layer may have set.
 *
 * It reads the entity's field values by name, so the entity hands over
 * `get_object_vars($this)` and keeps no serialisation code of its own. The
 * collection fields read as `[]` when unset, as the entity's getters return them.
 * The other way round, it fills an entity from such an array (`hydrate()`).
 *
 * @spec exclude object plumbing moved out of the entity, not a capability of its own
 */
final class ObjectEntityJson {

	/**
	 * The collection fields that serialise as `[]` instead of null when unset.
	 *
	 * @var string[]
	 */
	public const EMPTY_AS_ARRAY = [
		'files',
		'relations',
		'authorization',
		'validation',
		'quality',
		'deleted',
		'archived',
		'frozen',
		'groups',
		'geo',
		'retention',
		'tmlo',
	];

	/**
	 * The transient `@self` keys and the entity field each is read from: first what the read
	 * path rendered onto the object, then what it is for this reader (`favourite` mirrors `watching`).
	 *
	 * @var array<string, string>
	 */
	private const TRANSIENT_FIELDS = [
		'relevance'               => 'relevance',
		'urn'                     => 'urn',
		'translationCompleteness' => 'translationCompleteness',
		'_retention'              => 'archivalRetention',
		'_clocks'                 => 'retentionClocks',
		'registry'                => 'registryState',
		'fieldRules'              => 'fieldRules',
		'key'                     => 'identityKey',
		'confidentiality'         => 'confidentiality',
		'matchedFile'             => 'matchedFile',
		'matchedFileId'           => 'matchedFileId',
		'matchedMember'           => 'matchedMember',
		'droppedProperties'       => 'droppedProperties',
		'watching'                => 'watching',
		'watcherCount'            => 'watcherCount',
		'unread'                  => 'unread',
		'watchNotify'             => 'watchNotify',
		'favourite'               => 'watching',
		'viewedAt'                => 'viewedAt',
		'childCount'              => 'childCount',
		'parentHidden'            => 'parentHidden',
		'can'                     => 'can',
		'readOnlyProperties'      => 'readOnlyProperties',
	];

	/**
	 * Fill an entity from an array of field values through its setters (see EmptyJsonHydration).
	 *
	 * @param ObjectEntity         $entity The entity to fill.
	 * @param array<string, mixed> $object The field values by name.
	 *
	 * @return void
	 *
	 * @spec exclude object plumbing moved out of the entity, not a capability of its own
	 */
	public function hydrate(ObjectEntity $entity, array $object): void {
		(new EmptyJsonHydration())->hydrate(entity: $entity, object: $object);
	}//end hydrate()

	/**
	 * The persisted part of `@self`: identity, ownership and lifecycle.
	 *
	 * @param array<string, mixed> $fields The entity's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude object plumbing moved out of the entity, not a capability of its own
	 */
	public function metadata(array $fields): array {
		foreach (self::EMPTY_AS_ARRAY as $name) {
			$fields[$name] = ($fields[$name] ?? []);
		}

		return array_merge(
			$this->identity(fields: $fields),
			$this->ownership(fields: $fields),
			$this->lifecycle(fields: $fields)
		);
	}//end metadata()

	/**
	 * The transient fields, keyed by their name in `@self`; null when not rendered.
	 *
	 * The first group the render layer derived for the object itself, the
	 * second answers for the current reader. ObjectTransientFields drops the
	 * null ones.
	 *
	 * @param array<string, mixed> $fields The entity's field values by name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude object plumbing moved out of the entity, not a capability of its own
	 */
	public function transient(array $fields): array {
		$transient = [];
		foreach (self::TRANSIENT_FIELDS as $key => $name) {
			$transient[$key] = ($fields[$name] ?? null);
		}

		return $transient;
	}//end transient()

	/**
	 * A date as ISO 8601, or null.
	 *
	 * @param DateTimeInterface|null $date The date to format.
	 *
	 * @return string|null
	 *
	 * @spec exclude object plumbing moved out of the entity, not a capability of its own
	 */
	public static function isoDate(?DateTimeInterface $date): ?string {
		if ($date === null) {
			return null;
		}

		return $date->format('c');
	}//end isoDate()

	/**
	 * What the object is and where it lives: identity, register and schema.
	 *
	 * @param array<string, mixed> $fields The entity's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function identity(array $fields): array {
		return [
			'id' => ($fields['uuid'] ?? null),
			'slug' => ($fields['slug'] ?? null),
			'name' => ($fields['name'] ?? $fields['uuid'] ?? null),
			// No fallback: the row id is not a description, and showed as "1" on cards.
			'description' => ($fields['description'] ?? null),
			'summary' => ($fields['summary'] ?? null),
			'image' => ($fields['image'] ?? null),
			'uri' => ($fields['uri'] ?? null),
			'version' => ($fields['version'] ?? null),
			'register' => ($fields['register'] ?? null),
			'schema' => ($fields['schema'] ?? null),
			'schemaVersion' => ($fields['schemaVersion'] ?? null),
		];
	}//end identity()

	/**
	 * What the object holds and who holds it: files, relations, lock, owner and access.
	 *
	 * @param array<string, mixed> $fields The entity's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function ownership(array $fields): array {
		$ownership = [];
		$names     = [
			'files', 'relations', 'locked', 'owner', 'organisation', 'groups', 'authorization',
			'folder', 'application', 'validation', 'quality', 'geo', 'retention', 'tmlo',
		];
		foreach ($names as $name) {
			$ownership[$name] = ($fields[$name] ?? null);
		}

		return $ownership;
	}//end ownership()

	/**
	 * Where the object is in its life: size, timestamps, the deleted, archived
	 * and frozen states, status, source and the linked Nextcloud items.
	 *
	 * @param array<string, mixed> $fields The entity's field values by name.
	 *
	 * @return array<string, mixed>
	 */
	private function lifecycle(array $fields): array {
		$lifecycle = [
			'size' => ($fields['size'] ?? null),
			'updated' => self::isoDate(date: ($fields['updated'] ?? null)),
			'lastUserActivity' => self::isoDate(date: ($fields['lastUserActivity'] ?? null)),
			'created' => self::isoDate(date: ($fields['created'] ?? null)),
		];
		foreach (['deleted', 'archived', 'frozen', 'status', 'source', 'mail', 'contacts', 'notes', 'todos', 'calendar', 'talk', 'deck'] as $name) {
			$lifecycle[$name] = ($fields[$name] ?? null);
		}

		return $lifecycle;
	}//end lifecycle()
}//end class
