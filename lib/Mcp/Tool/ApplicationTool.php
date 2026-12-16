<?php

/**
 * ApplicationTool
 *
 * LLphant function tool for AI agents to manage applications.
 * Provides CRUD operations for applications with RBAC enforcement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tool
 * @package  OCA\OpenRegister\Tool
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Tool;

use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ApplicationRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;

/**
 * ApplicationTool
 *
 * Provides function calling capabilities for AI agents to perform CRUD operations on applications.
 * All operations respect the agent's configured views, RBAC permissions, and organisation boundaries.
 *
 * @package OCA\OpenRegister\Tool
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class ApplicationTool extends AbstractTool implements ToolInterface {

	/**
	 * Constructor
	 *
	 * @param ToolCallTrail $trail The session that names the caller and the log of each call.
	 * @param ApplicationRecordsInterface<ApplicationInterface&Entity> $applicationMapper The application records
	 */
	public function __construct(
		ToolCallTrail $trail,
		private readonly ApplicationRecordsInterface $applicationMapper,
	) {
		parent::__construct(trail: $trail);
	}//end __construct()

	/**
	 * Get the tool name
	 *
	 * @return string Tool name
	 *
	 * @psalm-return 'Application Management'
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Application Management';
	}//end getName()

	/**
	 * Get the tool description
	 *
	 * @return string The tool description
	 *
	 * @psalm-return 'Manage applications: list, view, create, update, or delete with RBAC permissions.'
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		return 'Manage applications: list, view, create, update, or delete with RBAC permissions.';
	}//end getDescription()

	/**
	 * The function definitions, one row each: [name, subject, action,
	 * description, [parameter => [type, description]], required], expanded
	 * by {@see ToolFunctionTable::expand()}.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	protected const FUNCTIONS = [
		['list_applications', 'application', 'list', 'List all accessible applications with basic information.', [
			'limit' => ['integer', 'Maximum number of results to return (default: 50)'],
			'offset' => ['integer', 'Number of results to skip for pagination (default: 0)'],
		], []],
		['get_application', 'application', 'get', 'Get detailed application information by UUID.', [
			'uuid' => ['string', 'UUID of the application to retrieve'],
		], ['uuid']],
		['create_application', 'application', 'create', 'Create a new application with unique name.', [
			'name' => ['string', 'Name of the application (required)'],
			'description' => ['string', 'Description of what the application does'],
			'domain' => ['string', 'Domain or URL where the application is hosted'],
		], ['name']],
		['update_application', 'application', 'update', 'Update application (owner/update permission required). Provide UUID and fields to update.', [
			'uuid' => ['string', 'UUID of the application to update'],
			'name' => ['string', 'New name for the application'],
			'description' => ['string', 'New description'],
			'domain' => ['string', 'New domain or URL'],
		], ['uuid']],
		['delete_application', 'application', 'delete', 'Permanently delete application (owner/delete permission required). Cannot be undone.', [
			'uuid' => ['string', 'UUID of the application to delete'],
		], ['uuid']],
	];

	/**
	 * List applications
	 *
	 * @param int $limit Maximum number of results (default: 50)
	 * @param int $offset Offset for pagination (default: 0)
	 *
	 * @return (bool|mixed|string)[] Response with applications list
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function listApplications(int $limit = 50, int $offset = 0): array {
		try {
			return $this->applicationPage(limit: $limit, offset: $offset);
		} catch (\Exception $e) {
			$this->logger->error(
				message: '[ApplicationTool] Failed to list applications',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'error' => $e->getMessage(),
				]
			);
			return $this->formatError(message: 'Failed to list applications: ' . $e->getMessage());
		}//end try
	}//end listApplications()

	/**
	 * One page of the applications the caller may see, with the total.
	 *
	 * @param int $limit  Maximum number of results.
	 * @param int $offset Offset for pagination.
	 *
	 * @return array The formatted success response.
	 */
	private function applicationPage(int $limit, int $offset): array {
		$this->logListing(limit: $limit, offset: $offset);

		// Get applications via mapper (RBAC is enforced in mapper).
		$applications = $this->applicationMapper->findAllBy(query: new ListQuery(limit: $limit, offset: $offset));
		$total        = $this->applicationMapper->countAll();

		// Convert to array.
		$results = array_map(fn ($app) => $app->jsonSerialize(), $applications);

		return $this->formatSuccess(
			data: [
				'applications' => $results,
				'total' => $total,
				'limit' => $limit,
				'offset' => $offset,
			],
			message: "Found {$total} applications."
		);
	}//end applicationPage()

	/**
	 * Log a listing request.
	 *
	 * @param int $limit  Maximum number of results.
	 * @param int $offset Offset for pagination.
	 *
	 * @return void
	 */
	private function logListing(int $limit, int $offset): void {
		$this->logger->info(
			message: '[ApplicationTool] Listing applications',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'limit' => $limit,
				'offset' => $offset,
			]
		);
	}//end logListing()

	/**
	 * Get application details
	 *
	 * @param string $uuid Application UUID
	 *
	 * @return (bool|mixed|string)[] Response with application details
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function getApplication(string $uuid): array {
		try {
			return $this->fetchApplication(uuid: $uuid);
		} catch (DoesNotExistException $e) {
			return $this->formatError(message: "Application with UUID '{$uuid}' not found.");
		} catch (\Exception $e) {
			$this->logFailure(action: 'get', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
			return $this->formatError(message: 'Failed to get application: ' . $e->getMessage());
		}//end try
	}//end getApplication()

	/**
	 * Load one application and format it as the tool's answer.
	 *
	 * @param string $uuid Application UUID
	 *
	 * @return array The formatted success response.
	 *
	 * @throws DoesNotExistException When no application has that UUID.
	 * @throws \Exception When loading fails.
	 */
	private function fetchApplication(string $uuid): array {
		$this->logger->info(
			message: '[ApplicationTool] Getting application',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);

		// Find application (RBAC enforced in mapper).
		$application = $this->applicationMapper->findByUuid(uuid: $uuid);

		return $this->formatSuccess(
			data: $application->jsonSerialize(),
			message: "Application '{$application->getName()}' retrieved successfully."
		);
	}//end fetchApplication()

	/**
	 * Create application
	 *
	 * @param CreateApplicationCommand $command The application's name and optional description; the domain is not stored
	 *
	 * @return (bool|mixed|string)[] Response with created application
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function createApplication(CreateApplicationCommand $command): array {
		return $this->insertApplication(name: $command->name, description: $command->description);
	}//end createApplication()

	/**
	 * Insert a new application and report the outcome.
	 *
	 * @param string      $name        Application name
	 * @param string|null $description Application description; null or empty is skipped.
	 *
	 * @return (bool|mixed|string)[] Response with created application
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 */
	private function insertApplication(string $name, ?string $description): array {
		try {
			return $this->storeApplication(name: $name, description: $description);
		} catch (\Exception $e) {
			$this->logFailure(action: 'create', context: ['name' => $name, 'error' => $e->getMessage()]);
			return $this->formatError(message: 'Failed to create application: ' . $e->getMessage());
		}//end try
	}//end insertApplication()

	/**
	 * Create one application and format it as the tool's answer.
	 *
	 * @param string      $name        Application name
	 * @param string|null $description Application description; null or empty is skipped.
	 *
	 * @return array The formatted success response.
	 *
	 * @throws \Exception When the insert fails.
	 */
	private function storeApplication(string $name, ?string $description): array {
		$this->logger->info(
			message: '[ApplicationTool] Creating application',
			context: ['file' => __FILE__, 'line' => __LINE__, 'name' => $name]
		);

		// The mapper builds the entity from the fields and inserts it
		// (RBAC and organisation are enforced in the mapper).
		$application = $this->applicationMapper->createFromArray(data: self::creationFields(name: $name, description: $description));

		return $this->formatSuccess(
			data: $application->jsonSerialize(),
			message: "Application '{$name}' created successfully with UUID {$application->getUuid()}."
		);
	}//end storeApplication()

	/**
	 * The fields a new application is created from.
	 *
	 * @param string      $name        Application name
	 * @param string|null $description Application description; null or empty is skipped.
	 *
	 * @return array<string, string> The fields.
	 */
	private static function creationFields(string $name, ?string $description): array {
		$fields = ['name' => $name];
		if ($description !== null && $description !== '') {
			$fields['description'] = $description;
		}

		return $fields;
	}//end creationFields()

	/**
	 * Update application
	 *
	 * @param UpdateApplicationCommand $command The application's UUID and the fields to change; null keeps one, the domain is not stored
	 *
	 * @return (bool|mixed|string)[] Response with updated application
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function updateApplication(UpdateApplicationCommand $command): array {
		return $this->patchApplication(uuid: $command->uuid, fields: ['setName' => $command->name, 'setDescription' => $command->description]);
	}//end updateApplication()

	/**
	 * Change the non-null fields of an application and report the outcome.
	 *
	 * @param string                     $uuid   Application UUID
	 * @param array<string, string|null> $fields The fields, keyed by setter; null keeps one.
	 *
	 * @return (bool|mixed|string)[] Response with updated application
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 */
	private function patchApplication(string $uuid, array $fields): array {
		try {
			return $this->saveApplicationPatch(uuid: $uuid, fields: $fields);
		} catch (DoesNotExistException $e) {
			return $this->formatError(message: "Application with UUID '{$uuid}' not found.");
		} catch (\Exception $e) {
			$this->logFailure(action: 'update', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
			return $this->formatError(message: 'Failed to update application: ' . $e->getMessage());
		}//end try
	}//end patchApplication()

	/**
	 * Log a failed application action.
	 *
	 * @param string               $action  The action that failed: get, create, update or delete.
	 * @param array<string, mixed> $context The application's uuid or name, and the error message.
	 *
	 * @return void
	 */
	private function logFailure(string $action, array $context): void {
		$this->logger->error(
			message: '[ApplicationTool] Failed to '.$action.' application',
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end logFailure()

	/**
	 * Load, patch and save one application.
	 *
	 * @param string               $uuid   The application UUID.
	 * @param array<string, mixed> $fields Setter name → value; null values are left alone.
	 *
	 * @return array The formatted success response.
	 *
	 * @throws DoesNotExistException When no application has that UUID.
	 * @throws \Exception When loading or saving fails.
	 */
	private function saveApplicationPatch(string $uuid, array $fields): array {
		$this->logger->info(
			message: '[ApplicationTool] Updating application',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);

		// Find application (RBAC enforced in mapper).
		$application = $this->applicationMapper->findByUuid(uuid: $uuid);
		self::applySetters(entity: $application, fields: $fields);

		// Save changes (RBAC enforced in mapper).
		$application = $this->applicationMapper->update($application);

		return $this->formatSuccess(
			data: $application->jsonSerialize(),
			message: 'Application updated successfully.'
		);
	}//end saveApplicationPatch()

	/**
	 * Delete application
	 *
	 * @param string $uuid Application UUID
	 *
	 * @return (bool|mixed|string)[] Response confirming deletion
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteApplication(string $uuid): array {
		try {
			return $this->removeApplication(uuid: $uuid);
		} catch (DoesNotExistException $e) {
			return $this->formatError(message: "Application with UUID '{$uuid}' not found.");
		} catch (\Exception $e) {
			$this->logFailure(action: 'delete', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
			return $this->formatError(message: 'Failed to delete application: ' . $e->getMessage());
		}//end try
	}//end deleteApplication()

	/**
	 * Load and delete one application, and format the tool's answer.
	 *
	 * @param string $uuid Application UUID
	 *
	 * @return array The formatted success response.
	 *
	 * @throws DoesNotExistException When no application has that UUID.
	 * @throws \Exception When loading or deleting fails.
	 */
	private function removeApplication(string $uuid): array {
		$this->logger->info(
			message: '[ApplicationTool] Deleting application',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);

		// Find application (RBAC enforced in mapper).
		$application = $this->applicationMapper->findByUuid(uuid: $uuid);
		$name        = $application->getName();

		// Delete (RBAC enforced in mapper).
		$this->applicationMapper->delete($application);

		return $this->formatSuccess(data: ['uuid' => $uuid], message: "Application '{$name}' deleted successfully.");
	}//end removeApplication()

	/**
	 * Execute a function by name
	 *
	 * @param string $functionName Name of the function to execute
	 * @param array $parameters Function parameters
	 * @param string|null $userId User ID for session context (optional)
	 *
	 * @return array Response
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function executeFunction(string $functionName, array $parameters, ?string $userId = null): array {
		return $this->invokeFunction(functionName: $functionName, parameters: $parameters);
	}//end executeFunction()
}//end class
