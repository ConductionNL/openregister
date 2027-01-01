<?php

/**
 * Rewrites the node ids an object holds when its register's documents move.
 *
 * An object holds its folder's id and, in each file-typed property, the ids of
 * its files. After the move those ids name nodes on the old storage; this class
 * replaces them with the copies' ids and records one audit trail entry per
 * object it changed, action `document-store-move`. It reads every row of every
 * schema of the register in system context, so no object is skipped because the
 * caller could not see it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Generator;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Object folder and file property rewrite for one register.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class DocumentStoreObjects {

	/**
	 * The audit trail action of a rewritten object.
	 */
	public const ACTION = 'document-store-move';

	/**
	 * How many rows one read of a schema's table returns.
	 */
	private const CHUNK_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper The register's schemas.
	 * @param MagicMapperInterface       $objects     Reads every row of a schema's table and stores the rewritten object.
	 * @param AuditTrailMapperInterface  $auditTrails Records the rewrite.
	 * @param DocumentReferenceMap  $map          The shapes a file property takes.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly MagicMapperInterface $objects,
		private readonly AuditTrailMapperInterface $auditTrails,
		private readonly DocumentReferenceMap $map,
	) {
	}//end __construct()

	/**
	 * Replace every moved id an object of the register holds.
	 *
	 * @param Register        $register         The register whose documents moved.
	 * @param array<int, int> $moved            Old node id => new node id, files and folders.
	 * @param array<int, int> $withoutVersions  Old file id => old file id, files copied without their earlier versions.
	 *
	 * @return int The number of objects changed.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function rewrite(Register $register, array $moved, array $withoutVersions = []): int {
		$changed = 0;
		$relocation = ['moved' => $moved, 'withoutVersions' => $withoutVersions];
		foreach ($register->getSchemas() as $schemaId) {
			$schema = $this->schemaMapper->find(id: $schemaId, _extend: [], _rbac: false, _multitenancy: false);
			$run = ['register' => $register, 'schema' => $schema, 'properties' => self::fileProperties(schema: $schema)] + $relocation;
			foreach ($this->rows(register: $register, schema: $schema) as $object) {
				if ($this->rewriteOne(object: $object, run: $run) === true) {
					$changed++;
				}
			}
		}

		return $changed;
	}//end rewrite()

	/**
	 * Every row of a schema's table in a register, deleted ones included, in system context.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return Generator<int, ObjectEntity>
	 */
	private function rows(Register $register, Schema $schema): Generator {
		$filters = ['_includeDeleted' => true, '_rbac' => false, '_multitenancy' => false];
		$offset = 0;
		do {
			$objects = $this->objects->findAllInRegisterSchemaTable(
				table: new RegisterSchema(register: $register, schema: $schema),
				listing: new ListQuery(limit: self::CHUNK_SIZE, offset: $offset, filters: $filters)
			);
			$full = (count($objects) === self::CHUNK_SIZE);
			yield from $objects;
			$offset += self::CHUNK_SIZE;
		} while ($full === true);
	}//end rows()

	/**
	 * Rewrite one object, store it and record it, when it holds a moved id.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $run    Its register, schema and file properties (`register`, `schema`,
	 *                                     `properties`), the moved ids old => new (`moved`) and the files
	 *                                     copied without versions (`withoutVersions`).
	 *
	 * @psalm-param array{register: Register, schema: Schema, properties: list<string>, moved: array<int, int>, withoutVersions: array<int, int>} $run
	 *
	 * @return bool Whether the object changed.
	 */
	private function rewriteOne(ObjectEntity $object, array $run): bool {
		$old = clone $object;
		$held = $this->map->objectFileIds(object: $object->getObject(), properties: $run['properties']);

		$changed = self::moveFolder(object: $object, moved: $run['moved']);
		if ($this->rewriteData(object: $object, run: $run) === true) {
			$changed = true;
		}

		if ($changed === false) {
			return false;
		}

		$this->store(change: ['old' => $old, 'new' => $object, 'held' => $held], run: $run);
		return true;
	}//end rewriteOne()

	/**
	 * Point the object's file properties at the moved ids, when any of them moved.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $run    Its file properties (`properties`) and the moved ids old => new (`moved`).
	 *
	 * @psalm-param array{register: Register, schema: Schema, properties: list<string>, moved: array<int, int>, withoutVersions: array<int, int>} $run
	 *
	 * @return bool Whether the data changed.
	 */
	private function rewriteData(ObjectEntity $object, array $run): bool {
		$data      = $object->getObject();
		$rewritten = $this->map->rewriteObject(object: $data, properties: $run['properties'], moved: $run['moved']);
		if ($rewritten === $data) {
			return false;
		}

		$object->setObject($rewritten);
		return true;
	}//end rewriteData()

	/**
	 * Store the rewritten object and record the rewrite in its audit trail.
	 *
	 * @param array<string, mixed> $change The object before the rewrite (`old`), the rewritten object (`new`)
	 *                                     and property => the file ids it held before the rewrite (`held`).
	 * @param array<string, mixed> $run    Its register and schema, and the files copied without versions.
	 *
	 * @psalm-param array{old: ObjectEntity, new: ObjectEntity, held: array<string, list<int>>} $change
	 * @psalm-param array{register: Register, schema: Schema, properties: list<string>, moved: array<int, int>, withoutVersions: array<int, int>} $run
	 *
	 * @return void
	 */
	private function store(array $change, array $run): void {
		$this->objects->update(entity: $change['new'], register: $run['register'], schema: $run['schema'], oldEntity: $change['old']);
		$this->auditTrails->createAuditTrail(
			old: $change['old'],
			new: $change['new'],
			action: self::ACTION,
			cascadeContext: self::context(held: $change['held'], withoutVersions: $run['withoutVersions'])
		);
	}//end store()

	/**
	 * Point the object at its folder's new node id, when that folder moved.
	 *
	 * @param ObjectEntity    $object The object.
	 * @param array<int, int> $moved  Old node id => new node id.
	 *
	 * @return bool Whether the folder changed.
	 */
	private static function moveFolder(ObjectEntity $object, array $moved): bool {
		$folder = $object->getFolder();
		if (is_string($folder) === false || ctype_digit($folder) === false || isset($moved[(int)$folder]) === false) {
			return false;
		}

		$object->setFolder((string)$moved[(int)$folder]);
		return true;
	}//end moveFolder()

	/**
	 * What the audit entry records beyond the change: files copied without earlier versions.
	 *
	 * @param array<string, list<int>> $held            Property => the file ids it held.
	 * @param array<int, int>          $withoutVersions Files copied without their earlier versions.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function context(array $held, array $withoutVersions): ?array {
		$without = [];
		foreach ($held as $ids) {
			$without = array_merge($without, self::copiedWithoutVersions(ids: $ids, withoutVersions: $withoutVersions));
		}

		if ($without === []) {
			return null;
		}

		return ['documentStoreMove' => ['withoutEarlierVersions' => $without]];
	}//end context()

	/**
	 * The ids among one property's file ids that were copied without their earlier versions.
	 *
	 * @param list<int>       $ids             The file ids one property held.
	 * @param array<int, int> $withoutVersions Files copied without their earlier versions.
	 *
	 * @return list<int>
	 */
	private static function copiedWithoutVersions(array $ids, array $withoutVersions): array {
		$without = [];
		foreach ($ids as $id) {
			if (isset($withoutVersions[$id]) === true) {
				$without[] = $id;
			}
		}

		return $without;
	}//end copiedWithoutVersions()

	/**
	 * The names of a schema's file-typed properties (`file`, or an array of `file`).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string>
	 */
	private static function fileProperties(Schema $schema): array {
		$names = [];
		foreach ($schema->getProperties() as $name => $config) {
			if (self::isFileProperty(config: $config) === true) {
				$names[] = (string)$name;
			}
		}

		return $names;
	}//end fileProperties()

	/**
	 * Whether one property config is file-typed: `file`, or an array whose items are `file`.
	 *
	 * @param mixed $config The property's config.
	 *
	 * @return bool
	 */
	private static function isFileProperty(mixed $config): bool {
		if (is_array($config) === false) {
			return false;
		}

		$type = ($config['type'] ?? '');
		if ($type === 'array') {
			$type = ($config['items']['type'] ?? '');
		}

		return $type === 'file';
	}//end isFileProperty()
}//end class
