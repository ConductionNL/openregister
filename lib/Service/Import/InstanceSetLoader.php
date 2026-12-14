<?php

/**
 * InstanceSetLoader: loads a portable instance set into this instance, row by row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCP\IAppConfig;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Loads what {@see InstanceSetSerialiser} wrote (D-5).
 *
 * Every register goes through the existing configuration import, tracked on
 * a configuration of its own, so its schemas and objects land the way an
 * installed configuration's do. The outcome has one row per register, schema,
 * object, file and configuration key: `loaded`, `skipped` (already present
 * and unchanged, or a configuration key this instance already sets), `failed`
 * with the error, or `needs-secret` for every secret the set left out, so the
 * administrator knows what to supply again. A register that fails does not
 * stop the others.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class InstanceSetLoader {

	/**
	 * The app whose configuration the set carries.
	 */
	private const APP = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param ConfigurationTransferInterface $transfer       Imports one register export.
	 * @param ConfigurationMapperInterface   $configurations Tracks each loaded register.
	 * @param ObjectFileCarrierInterface     $files          Writes the objects' files.
	 * @param IAppConfig                     $appConfig      The app configuration.
	 * @param ObjectOperationsInterface|null $objects        Saves the objects the import leaves alone (no slug).
	 * @param RegisterMapperInterface|null   $registers      Finds a loaded register the import result does not list.
	 */
	public function __construct(
		private readonly ConfigurationTransferInterface $transfer,
		private readonly ConfigurationMapperInterface $configurations,
		private readonly ObjectFileCarrierInterface $files,
		private readonly IAppConfig $appConfig,
		private readonly ?ObjectOperationsInterface $objects=null,
		private readonly ?RegisterMapperInterface $registers=null,
	) {
	}//end __construct()

	/**
	 * Load a set and report one outcome row per item.
	 *
	 * @param array<string, mixed>                    $set      The set as serialised.
	 * @param (callable(list<array<string, mixed>>): void)|null $progress Called after each register with the rows so far.
	 *
	 * @return list<array<string, mixed>> The outcome rows.
	 *
	 * @throws InvalidArgumentException When the data is not an instance set this version can read.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function load(array $set, ?callable $progress=null): array {
		self::assertReadable(set: $set);

		$rows = array_merge(
			$this->loadRegisters(set: $set, progress: $progress),
			$this->loadConfiguration(values: (array)($set['configuration'] ?? []))
		);
		foreach ((array)($set['secrets']['paths'] ?? []) as $path) {
			$rows[] = ['kind' => 'secret', 'item' => (string)$path, 'status' => 'needs-secret'];
		}

		return $rows;
	}//end load()

	/**
	 * Load every register of a set with its files, reporting progress after each.
	 *
	 * @param array<string, mixed>                              $set      The set as serialised.
	 * @param (callable(list<array<string, mixed>>): void)|null $progress Called after each register with the rows so far.
	 *
	 * @return list<array<string, mixed>> The registers' rows.
	 */
	private function loadRegisters(array $set, ?callable $progress): array {
		$rows  = [];
		$files = (array)($set['files'] ?? []);
		foreach ((array)($set['registers'] ?? []) as $name => $export) {
			$rows = array_merge(
				$rows,
				$this->loadRegister(name: (string)$name, export: (array)$export, files: (array)($files[$name] ?? []))
			);
			if ($progress !== null) {
				$progress($rows);
			}
		}

		return $rows;
	}//end loadRegisters()

	/**
	 * Refuse data that is not an instance set of a version this loader reads.
	 *
	 * @param array<string, mixed> $set The data.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not.
	 */
	private static function assertReadable(array $set): void {
		if (($set['format'] ?? null) !== InstanceSetSerialiser::FORMAT) {
			throw new InvalidArgumentException('This is not an OpenRegister instance set.');
		}

		if ((int)($set['version'] ?? 0) !== InstanceSetSerialiser::VERSION) {
			throw new InvalidArgumentException(
				'Instance set version '.(string)($set['version'] ?? '?').' cannot be loaded; this instance reads version '.InstanceSetSerialiser::VERSION.'.'
			);
		}
	}//end assertReadable()

	/**
	 * Load one register export and the files of its objects.
	 *
	 * @param string               $name   The register's name in the set.
	 * @param array<string, mixed> $export The register's configuration export.
	 * @param array<string, mixed> $files  The files by object uuid.
	 *
	 * @return list<array<string, mixed>> The register's rows.
	 */
	private function loadRegister(string $name, array $export, array $files): array {
		try {
			$configuration = $this->trackingConfiguration(name: $name, export: $export);
			$result        = $this->transfer->importFromJson(data: $export, configuration: $configuration, force: true);
		} catch (Throwable $error) {
			return [['kind' => 'register', 'item' => $name, 'status' => 'failed', 'error' => $error->getMessage()]];
		}

		$rows = [['kind' => 'register', 'item' => $name, 'status' => 'loaded']];
		$rows = array_merge($rows, self::schemaRows(result: $result));
		$saved = $this->saveUnlistedObjects(export: $export, result: $result, name: $name);
		$rows  = array_merge($rows, self::objectRows(export: $export, result: $result, saved: $saved));

		return array_merge($rows, $this->loadFiles(files: $files, registerId: self::firstRegisterId(result: $result)));
	}//end loadRegister()

	/**
	 * Create the configuration that tracks one loaded register.
	 *
	 * @param string               $name   The register's name in the set.
	 * @param array<string, mixed> $export The register's configuration export.
	 *
	 * @return Configuration The configuration the import records the register on.
	 */
	private function trackingConfiguration(string $name, array $export): Configuration {
		return $this->configurations->createFromArray(
			[
				'title'       => 'Instance set: '.$name,
				'description' => 'Loaded from an instance set.',
				'version'     => (string)($export['info']['version'] ?? '1.0.0'),
				'sourceType'  => 'store',
				'app'         => self::APP,
				'registers'   => [],
				'schemas'     => [],
				'objects'     => [],
			]
		);
	}//end trackingConfiguration()

	/**
	 * Save the objects the configuration import does not write: those without a slug.
	 *
	 * The configuration import writes only listed objects with an `@self.slug`
	 * (seed data, matched by slug). An exported register's objects usually have
	 * none, so they are saved here by their uuid through the normal save, which
	 * also re-encrypts field-encrypted properties with this instance's key.
	 * A failed save is reported on the object's row, not thrown.
	 *
	 * @param array<string, mixed> $export The register export.
	 * @param array<string, mixed> $result The configuration import's result.
	 * @param string               $name   The register's slug in the set.
	 *
	 * @return array<string, true|string> Per uuid, true when saved or the error.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
	 */
	private function saveUnlistedObjects(array $export, array $result, string $name): array {
		$registerId = self::firstRegisterId(result: $result) ?? $this->registerIdOf(slug: $name);
		if ($this->objects === null || $registerId === null) {
			return [];
		}

		$saved = [];
		foreach (self::unlistedObjects(export: $export, schemaIds: self::schemaIdsBySlug(result: $result)) as [$uuid, $object, $schemaId]) {
			$target       = new ObjectFindTarget(register: $registerId, schema: $schemaId);
			$saved[$uuid] = $this->saveUnlistedObject(object: $object, options: new ObjectSaveOptions(target: $target, uuid: $uuid));
		}

		return $saved;
	}//end saveUnlistedObjects()

	/**
	 * The schema ids the import wrote, by slug.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return array<string, int> The ids.
	 */
	private static function schemaIdsBySlug(array $result): array {
		$schemaIds = [];
		foreach ((array)($result['schemas'] ?? []) as $schema) {
			$schemaIds[(string)$schema->getSlug()] = (int)$schema->getId();
		}

		return $schemaIds;
	}//end schemaIdsBySlug()

	/**
	 * The exported objects the configuration import leaves alone: with an id, of a written schema, without a slug.
	 *
	 * @param array<string, mixed> $export    The register export.
	 * @param array<string, int>   $schemaIds The written schemas' ids by slug.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>, 2: int}> Each object's uuid, the object and its schema id.
	 */
	private static function unlistedObjects(array $export, array $schemaIds): array {
		$unlisted = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$uuid     = ExportedObjectUuid::of(object: $object);
			$schemaId = ($schemaIds[(string)($object['@self']['schema'] ?? '')] ?? null);
			if ($uuid !== null && $schemaId !== null && empty($object['@self']['slug'] ?? null) === true) {
				$unlisted[] = [$uuid, $object, $schemaId];
			}
		}

		return $unlisted;
	}//end unlistedObjects()

	/**
	 * Save one exported object through the normal save, without its export metadata.
	 *
	 * @param array<string, mixed> $object  The exported object.
	 * @param ObjectSaveOptions    $options Its register, schema and uuid.
	 *
	 * @return true|string True when saved, else the error.
	 */
	private function saveUnlistedObject(array $object, ObjectSaveOptions $options): true|string {
		$payload = $object;
		unset($payload['@self'], $payload['id']);
		try {
			$this->objects?->saveObject(object: $payload, options: $options, _rbac: false, _multitenancy: false);
			return true;
		} catch (Throwable $error) {
			return $error->getMessage();
		}
	}//end saveUnlistedObject()

	/**
	 * The id of a register by slug, read without RBAC or tenancy; null when there is none.
	 *
	 * An import that restores a register it already knew may not list it in its result.
	 *
	 * @param string $slug The register's slug.
	 *
	 * @return int|null The id.
	 */
	private function registerIdOf(string $slug): ?int {
		if ($this->registers === null) {
			return null;
		}

		try {
			return (int)$this->registers->find(id: $slug, _rbac: false, _multitenancy: false)->getId();
		} catch (Throwable $error) {
			return null;
		}
	}//end registerIdOf()

	/**
	 * One row per schema the import wrote or refused.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function schemaRows(array $result): array {
		$rows = [];
		foreach ((array)($result['schemas'] ?? []) as $schema) {
			$rows[] = ['kind' => 'schema', 'item' => (string)$schema->getSlug(), 'status' => 'loaded'];
		}

		foreach ((array)($result['failed']['schemas'] ?? []) as $failed) {
			$rows[] = [
				'kind'   => 'schema',
				'item'   => (string)($failed['slug'] ?? $failed['key'] ?? ''),
				'status' => 'failed',
				'error'  => (string)($failed['error'] ?? ''),
			];
		}

		return $rows;
	}//end schemaRows()

	/**
	 * One row per object in the export: loaded when the import or the loader wrote it, failed with its error, else skipped.
	 *
	 * @param array<string, mixed>       $export The register's configuration export.
	 * @param array<string, mixed>       $result The configuration import's result.
	 * @param array<string, true|string> $saved  The loader's own saves by uuid: true, or the error.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function objectRows(array $export, array $result, array $saved=[]): array {
		$written = $saved;
		foreach ((array)($result['objects'] ?? []) as $object) {
			$written[(string)$object->getUuid()] = true;
		}

		$rows = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$rows[] = self::objectRow(object: $object, written: $written);
		}

		return $rows;
	}//end objectRows()

	/**
	 * The row of one exported object: failed without an id or with a save error, loaded when written, else skipped.
	 *
	 * @param mixed                      $object  The exported object.
	 * @param array<string, true|string> $written Per uuid, true when written or the save error.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function objectRow(mixed $object, array $written): array {
		$uuid = ExportedObjectUuid::of(object: $object);
		if ($uuid === null) {
			return ['kind' => 'object', 'item' => '', 'status' => 'failed', 'error' => 'The object carries no id.'];
		}

		if (is_string($written[$uuid] ?? null) === true) {
			return ['kind' => 'object', 'item' => $uuid, 'status' => 'failed', 'error' => $written[$uuid]];
		}

		$status = 'skipped';
		if (isset($written[$uuid]) === true) {
			$status = 'loaded';
		}

		return ['kind' => 'object', 'item' => $uuid, 'status' => $status];
	}//end objectRow()

	/**
	 * The id of the register the import wrote, when it wrote one.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return int|null
	 */
	private static function firstRegisterId(array $result): ?int {
		foreach ((array)($result['registers'] ?? []) as $register) {
			return (int)$register->getId();
		}

		return null;
	}//end firstRegisterId()

	/**
	 * Write the files of the loaded objects.
	 *
	 * @param array<string, mixed> $files      The files by object uuid.
	 * @param int|null             $registerId The register the objects were loaded into.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function loadFiles(array $files, ?int $registerId): array {
		$rows = [];
		foreach (self::fileEntries(files: $files) as $file) {
			$rows[] = $this->loadFile(file: $file, registerId: $registerId);
		}

		return $rows;
	}//end loadFiles()

	/**
	 * Every file entry of the set, with the uuid of the object it belongs to.
	 *
	 * @param array<string, mixed> $files The files by object uuid.
	 *
	 * @return list<array{0: int|string, 1: mixed}> Each entry's object uuid and the entry.
	 */
	private static function fileEntries(array $files): array {
		$entries = [];
		foreach ($files as $uuid => $objectFiles) {
			foreach ((array)$objectFiles as $entry) {
				$entries[] = [$uuid, $entry];
			}
		}

		return $entries;
	}//end fileEntries()

	/**
	 * Write one file entry to its object and report it.
	 *
	 * @param array{0: int|string, 1: mixed} $file       The object's uuid and the file entry.
	 * @param int|null                       $registerId The register the objects were loaded into.
	 *
	 * @return array<string, mixed> The file's row.
	 */
	private function loadFile(array $file, ?int $registerId): array {
		[$uuid, $entry] = $file;
		$name           = (string)($entry['name'] ?? '');
		$row            = ['kind' => 'file', 'item' => $uuid.'/'.$name];
		$content        = base64_decode((string)($entry['content'] ?? ''), true);
		if ($name === '' || $content === false) {
			return $row + ['status' => 'failed', 'error' => 'The file entry is unreadable.'];
		}

		try {
			$this->files->attach($uuid, $registerId, $name, $content);
			return $row + ['status' => 'loaded'];
		} catch (Throwable $error) {
			return $row + ['status' => 'failed', 'error' => $error->getMessage()];
		}
	}//end loadFile()

	/**
	 * Set every configuration key this instance does not set yet.
	 *
	 * A key the instance already sets is kept: its own hosts, paths and
	 * switches are this instance's, not the source's.
	 *
	 * @param array<string, mixed> $values The configuration values.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function loadConfiguration(array $values): array {
		$rows = [];
		foreach ($values as $key => $value) {
			$rows[] = $this->loadConfigurationKey(key: (string)$key, value: $value);
		}

		return $rows;
	}//end loadConfiguration()

	/**
	 * Set one configuration key unless this instance already sets it, and report it.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 *
	 * @return array<string, mixed> The key's row.
	 */
	private function loadConfigurationKey(string $key, mixed $value): array {
		$row = ['kind' => 'configuration', 'item' => $key];
		try {
			if ($this->appConfig->hasKey(self::APP, $key, null) === true) {
				return $row + ['status' => 'skipped', 'reason' => 'This instance already sets it.'];
			}

			$this->setValue(key: $key, value: $value);
			return $row + ['status' => 'loaded'];
		} catch (Throwable $error) {
			return $row + ['status' => 'failed', 'error' => $error->getMessage()];
		}
	}//end loadConfigurationKey()

	/**
	 * Store one value with the setter for its type.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	private function setValue(string $key, mixed $value): void {
		match (true) {
			is_bool($value) => $this->appConfig->setValueBool(self::APP, $key, $value),
			is_int($value) => $this->appConfig->setValueInt(self::APP, $key, $value),
			is_float($value) => $this->appConfig->setValueFloat(self::APP, $key, $value),
			is_array($value) => $this->appConfig->setValueArray(self::APP, $key, $value),
			default => $this->appConfig->setValueString(self::APP, $key, (string)$value),
		};
	}//end setValue()
}//end class
