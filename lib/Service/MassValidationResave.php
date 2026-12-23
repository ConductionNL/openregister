<?php

/**
 * OpenRegister Mass Validation Resave
 *
 * Reads the objects of one mass validation run and re-saves them batch by batch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Counts the objects of every magic table and re-saves them a batch at a time,
 * for {@see MassValidationRun}.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
 */
final class MassValidationResave {

	/**
	 * The service that re-saves objects, resolved on the first save.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Every magic table as its search query and object count, read on first use.
	 *
	 * @var list<array{query: array, count: int}>|null
	 */
	private ?array $tables = null;

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface $objectMapper Mapper that counts and reads the objects.
	 * @param LoggerInterface      $logger       Logger.
	 * @param ContainerInterface   $container    Container that provides the ObjectService at save time.
	 * @param array{mode: string, max_objects: int, batch_size: int, collect_errors: bool} $config The run's configuration.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function __construct(
		private readonly MagicMapperInterface $objectMapper,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly array $config,
	) {
	}//end __construct()

	/**
	 * Number of objects to validate: all objects, capped by max_objects when set.
	 *
	 * @return int The object count.
	 */
	public function countObjects(): int {
		$totalObjects = array_sum(array_column($this->tables(), 'count'));

		$maxObjects = $this->config['max_objects'];
		if ($maxObjects > 0 && $maxObjects < $totalObjects) {
			return $maxObjects;
		}

		return $totalObjects;
	}//end countObjects()

	/**
	 * Re-save the objects of one batch job.
	 *
	 * Without collect_errors the batch stops at its first failure. Serial runs log each failure.
	 *
	 * @param array $job The batch job.
	 *
	 * @return array{processed: int, successful: int, failed: int, errors: list<array>, duration: float}
	 */
	public function saveBatch(array $job): array {
		$batchStartTime = microtime(true);
		$objects = $this->objectsAt(offset: $job['offset'], limit: $job['limit']);

		$batch = $this->resaveAll(objects: $objects);
		$batch['failed'] = count($batch['errors']);
		$batch['duration'] = microtime(true) - $batchStartTime;
		return $batch;
	}//end saveBatch()

	/**
	 * Every magic table, as the query that names its register and schema and its object count.
	 *
	 * Objects live in one table per register and schema; a search or count that
	 * names neither answers nothing, so the run walks the tables.
	 *
	 * @return list<array{query: array, count: int}>
	 */
	private function tables(): array {
		if ($this->tables !== null) {
			return $this->tables;
		}

		$this->tables = [];
		foreach ($this->objectMapper->getAllRegisterSchemaPairs() as $pair) {
			$query = [
				'@self' => ['register' => (int)$pair['registerId'], 'schema' => (int)$pair['schemaId']],
				'_rbac' => false,
				'_multitenancy' => false,
			];
			$count = $this->objectMapper->countSearchObjects(query: $query, _activeOrgUuid: null, _rbac: false, _multitenancy: false);
			$this->tables[] = ['query' => $query, 'count' => $count];
		}

		return $this->tables;
	}//end tables()

	/**
	 * The objects at a run-wide offset, read table by table in the order of tables().
	 *
	 * @param int $offset The run-wide offset.
	 * @param int $limit  The number of objects.
	 *
	 * @return list<ObjectEntity>
	 */
	private function objectsAt(int $offset, int $limit): array {
		$objects = [];
		foreach ($this->tables() as $table) {
			if ($limit <= 0) {
				break;
			}

			if ($offset >= $table['count']) {
				$offset -= $table['count'];
				continue;
			}

			$page = $this->objectMapper->searchObjects(
				query: $table['query'] + ['_limit' => $limit, '_offset' => $offset],
				_activeOrgUuid: null,
				_rbac: false,
				_multitenancy: false
			);
			if (is_array($page) === true) {
				$objects = array_merge($objects, $page);
			}

			$limit -= min($limit, $table['count'] - $offset);
			$offset = 0;
		}//end foreach

		return $objects;
	}//end objectsAt()

	/**
	 * Re-save objects in order, stopping at the first failure unless collect_errors is set.
	 *
	 * @param iterable<ObjectEntity> $objects The objects.
	 *
	 * @return array{processed: int, successful: int, failed: int, errors: list<array>} The counts.
	 */
	private function resaveAll(iterable $objects): array {
		$batch = ['processed' => 0, 'successful' => 0, 'failed' => 0, 'errors' => []];
		foreach ($objects as $object) {
			$batch['processed']++;
			$error = $this->resave(object: $object);
			if ($error !== null) {
				$batch['errors'][] = $error;
				if ($this->config['collect_errors'] === false) {
					break;
				}
			}
		}

		// Every re-saved object either succeeded or left exactly one error entry.
		$batch['successful'] = ($batch['processed'] - count($batch['errors']));
		return $batch;
	}//end resaveAll()

	/**
	 * Re-save one object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array|null The error entry, or null when the save succeeded.
	 */
	private function resave(ObjectEntity $object): ?array {
		try {
			// Re-saving triggers all business logic; saveObject() signals failure by throwing.
			$this->objectService()->saveObject(
				object: $object->getObject(),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
					uuid: $object->getUuid(),
					extend: []
				)
			);
			return null;
		} catch (Exception $e) {
			return $this->recordFailure(object: $object, error: $e);
		}
	}//end resave()

	/**
	 * The ObjectService, taken from the container on first use: SettingsService cannot
	 * receive it at construction because ObjectService depends on it.
	 *
	 * @return ObjectOperationsInterface The service that re-saves objects.
	 */
	private function objectService(): ObjectOperationsInterface {
		if ($this->objectService === null) {
			$this->objectService = $this->container->get(ObjectOperationsInterface::class);
		}

		return $this->objectService;
	}//end objectService()

	/**
	 * Describe a failed re-save, logging it in serial mode.
	 *
	 * @param ObjectEntity $object The object that failed.
	 * @param Exception    $error  The failure.
	 *
	 * @return array The error entry.
	 */
	private function recordFailure(ObjectEntity $object, Exception $error): array {
		$batchMode = 'parallel_optimized';
		if ($this->config['mode'] !== 'parallel') {
			$batchMode = 'serial_optimized';
			$this->logFailure(object: $object, error: $error);
		}

		return [
			'object_id' => $object->getUuid(),
			'object_name' => $object->getName() ?? $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
			'error' => $error->getMessage(),
			'batch_mode' => $batchMode,
		];
	}//end recordFailure()

	/**
	 * Log a failed re-save.
	 *
	 * @param ObjectEntity $object The object that failed.
	 * @param Exception    $error  The failure.
	 *
	 * @return void
	 */
	private function logFailure(ObjectEntity $object, Exception $error): void {
		$this->logger->error(
			message: "[SettingsService] Mass validation failed for object {$object->getUuid()}: {$error->getMessage()}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logFailure()
}//end class
