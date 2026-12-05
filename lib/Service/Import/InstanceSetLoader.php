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
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCP\IAppConfig;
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
	 */
	public function __construct(
		private readonly ConfigurationTransferInterface $transfer,
		private readonly ConfigurationMapperInterface $configurations,
		private readonly ObjectFileCarrierInterface $files,
		private readonly IAppConfig $appConfig,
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

		$rows      = [];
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

		$rows = array_merge($rows, $this->loadConfiguration(values: (array)($set['configuration'] ?? [])));
		foreach ((array)($set['secrets']['paths'] ?? []) as $path) {
			$rows[] = ['kind' => 'secret', 'item' => (string)$path, 'status' => 'needs-secret'];
		}

		return $rows;
	}//end load()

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
			$configuration = $this->configurations->createFromArray(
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
			$result = $this->transfer->importFromJson(data: $export, configuration: $configuration, force: true);
		} catch (Throwable $error) {
			return [['kind' => 'register', 'item' => $name, 'status' => 'failed', 'error' => $error->getMessage()]];
		}

		$rows = [['kind' => 'register', 'item' => $name, 'status' => 'loaded']];
		$rows = array_merge($rows, self::schemaRows(result: $result));
		$rows = array_merge($rows, self::objectRows(export: $export, result: $result));

		return array_merge($rows, $this->loadFiles(files: $files, registerId: self::firstRegisterId(result: $result)));
	}//end loadRegister()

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
	 * One row per object in the export: loaded when the import wrote it, else skipped.
	 *
	 * @param array<string, mixed> $export The register's configuration export.
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function objectRows(array $export, array $result): array {
		$written = [];
		foreach ((array)($result['objects'] ?? []) as $object) {
			$written[(string)$object->getUuid()] = true;
		}

		$rows = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$uuid = InstanceFileCollector::uuidOf(object: $object);
			if ($uuid === null) {
				$rows[] = ['kind' => 'object', 'item' => '', 'status' => 'failed', 'error' => 'The object carries no id.'];
				continue;
			}

			$status = 'skipped';
			if (isset($written[$uuid]) === true) {
				$status = 'loaded';
			}

			$rows[] = ['kind' => 'object', 'item' => $uuid, 'status' => $status];
		}

		return $rows;
	}//end objectRows()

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
		foreach ($files as $uuid => $entries) {
			foreach ((array)$entries as $entry) {
				$name = (string)($entry['name'] ?? '');
				$row  = ['kind' => 'file', 'item' => $uuid.'/'.$name];
				$content = base64_decode((string)($entry['content'] ?? ''), true);
				if ($name === '' || $content === false) {
					$rows[] = $row + ['status' => 'failed', 'error' => 'The file entry is unreadable.'];
					continue;
				}

				try {
					$this->files->attach($uuid, $registerId, $name, $content);
					$rows[] = $row + ['status' => 'loaded'];
				} catch (Throwable $error) {
					$rows[] = $row + ['status' => 'failed', 'error' => $error->getMessage()];
				}
			}
		}//end foreach

		return $rows;
	}//end loadFiles()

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
			$key = (string)$key;
			$row = ['kind' => 'configuration', 'item' => $key];
			try {
				if ($this->appConfig->hasKey(self::APP, $key, null) === true) {
					$rows[] = $row + ['status' => 'skipped', 'reason' => 'This instance already sets it.'];
					continue;
				}

				$this->setValue(key: $key, value: $value);
				$rows[] = $row + ['status' => 'loaded'];
			} catch (Throwable $error) {
				$rows[] = $row + ['status' => 'failed', 'error' => $error->getMessage()];
			}
		}

		return $rows;
	}//end loadConfiguration()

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
