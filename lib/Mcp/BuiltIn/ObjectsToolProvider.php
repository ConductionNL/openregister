<?php

/**
 * Built-in objects MCP tool provider.
 *
 * Exposes CRUD operations on OpenRegister objects as an MCP tool
 * under the namespaced id `openregister.objects`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * ObjectsToolProvider
 *
 * Built-in IMcpToolProvider for object CRUD operations. All tool logic is
 * relocated from McpToolsService::executeObjects() into invokeTool().
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @psalm-suppress UnusedClass - Injected via DI container
 */
class ObjectsToolProvider extends AbstractBuiltInToolProvider {

	/**
	 * Tool id for the objects tool
	 */
	public const TOOL_ID = 'openregister.objects';

	/**
	 * Constructor
	 *
	 * @param ObjectOperationsInterface $objectService Object service facade
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The tool definitions.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected const TOOLS = [
		[
			'id' => self::TOOL_ID,
			'name' => 'objects',
			'description' => 'Manage objects (data records stored in a register under a schema)',
			'inputSchema' => [
				'type' => 'object',
				'properties' => [
					...CrudToolSchema::ACTION,
					'register' => [
						'type' => 'integer',
						'description' => 'Register ID (required for all object actions)',
					],
					'schema' => [
						'type' => 'integer',
						'description' => 'Schema ID (required for all object actions)',
					],
					'id' => [
						'type' => 'string',
						'description' => 'Object UUID (required for get, update, delete)',
					],
					'data' => [
						'type' => 'object',
						'description' => 'Object data fields (for create and update)',
					],
					...CrudToolSchema::PAGING,
				],
				'required' => ['action', 'register', 'schema'],
			],
		],
	];

	/**
	 * Invoke the objects tool.
	 *
	 * @param string $toolId Must be "openregister.objects"
	 * @param array<string, mixed> $arguments Tool arguments with action, register, schema, id, data
	 *
	 * @return array<string, mixed> JSON-encodable result
	 *
	 * @throws InvalidArgumentException If action is unknown or required params missing
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The tool-provider contract passes the tool id;
	 *     this provider serves one tool.
	 */
	#[\Override]
	public function invokeTool(string $toolId, array $arguments): array {
		$this->scopeTo(arguments: $arguments);

		$action = $arguments['action'] ?? null;

		return match ($action) {
			'list' => $this->listObjects(arguments: $arguments),
			'get' => $this->getObject(arguments: $arguments),
			'create' => $this->createObject(arguments: $arguments),
			'update' => $this->updateObject(arguments: $arguments),
			'delete' => $this->deleteObject(arguments: $arguments),
			default => throw new InvalidArgumentException('Unknown action: ' . $action),
		};
	}//end invokeTool()

	/**
	 * Point the object service at the register and schema the arguments name.
	 *
	 * @param array<string, mixed> $arguments The tool arguments, with register and schema.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either is missing.
	 */
	private function scopeTo(array $arguments): void {
		$registerId = $arguments['register'] ?? null;
		$schemaId   = $arguments['schema'] ?? null;
		if ($registerId === null || $schemaId === null) {
			throw new InvalidArgumentException(
				'Both register and schema IDs are required for object operations'
			);
		}

		$this->objectService->setRegister($registerId);
		$this->objectService->setSchema($schemaId);
	}//end scopeTo()

	/**
	 * List objects.
	 *
	 * @param array<string, mixed> $arguments Contains optional limit and offset
	 *
	 * @return array<int, mixed> List of serialized objects
	 */
	private function listObjects(array $arguments): array {
		$config = [];
		if (isset($arguments['limit']) === true) {
			$config['limit'] = $arguments['limit'];
		}

		if (isset($arguments['offset']) === true) {
			$config['offset'] = $arguments['offset'];
		}

		// IDOR boundary (IMcpToolProvider contract): ObjectService::findAll
		// applies RBAC + multi-tenancy filtering by default; we rely on the
		// service-default behaviour because the object pipeline has many
		// filtering knobs and toggling them per-call would be fragile.
		// Do NOT pass _rbac: false or _multitenancy: false from this path.
		$objects = $this->objectService->findAll(config: $config);

		return array_map(
			callback: static fn ($obj) => $obj->jsonSerialize(),
			array: $objects
		);
	}//end listObjects()

	/**
	 * Get a single object.
	 *
	 * @param array<string, mixed> $arguments Must contain id (UUID)
	 *
	 * @return array<string, mixed> Serialized object
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function getObject(array $arguments): array {
		$this->requireParam(arguments: $arguments, param: 'id');
		$object = (new WriteCause())->asLookup(fn () => $this->objectService->find($arguments['id']));
		return $object->jsonSerialize();
	}//end getObject()

	/**
	 * Create an object.
	 *
	 * @param array<string, mixed> $arguments Must contain data
	 *
	 * @return array<string, mixed> Serialized created object
	 */
	private function createObject(array $arguments): array {
		$this->requireParam(arguments: $arguments, param: 'data');
		$object = $this->objectService->saveObject(object: $arguments['data']);
		return $object->jsonSerialize();
	}//end createObject()

	/**
	 * Update an object.
	 *
	 * @param array<string, mixed> $arguments Must contain id and data
	 *
	 * @return array<string, mixed> Serialized updated object
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function updateObject(array $arguments): array {
		$this->requireParam(arguments: $arguments, param: 'id');
		$this->requireParam(arguments: $arguments, param: 'data');
		// Read in the caller's scope first: the save then checks and writes that
		// object, in its own register and schema, by its uuid.
		$existing = (new WriteCause())->asLookup(fn () => $this->objectService->find($arguments['id']));
		$object = $this->objectService->saveObject(
			object: $arguments['data'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $existing->getRegister(), schema: $existing->getSchema()),
				uuid: ($existing->getUuid() ?? (string)$arguments['id'])
			)
		);
		return $object->jsonSerialize();
	}//end updateObject()

	/**
	 * Delete an object.
	 *
	 * @param array<string, mixed> $arguments Must contain id (UUID)
	 *
	 * @return array<string, mixed> Success message
	 */
	private function deleteObject(array $arguments): array {
		$this->requireParam(arguments: $arguments, param: 'id');
		$this->objectService->deleteObject(deletion: new ObjectDeletion(uuid: $arguments['id']));
		return ['deleted' => true, 'id' => $arguments['id']];
	}//end deleteObject()
}//end class
