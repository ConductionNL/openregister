<?php

/**
 * Audit Handler
 *
 * Handles audit trail and logging operations for objects.
 * Tracks all changes and access to objects for compliance and debugging.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Objects\Handlers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;

/**
 * AuditHandler
 *
 * Responsible for managing audit trails and logs for objects.
 *
 * RESPONSIBILITIES:
 * - Retrieve audit logs for objects
 * - Filter logs by various criteria
 * - Validate object ownership before showing logs
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Objects\Handlers
 */
class AuditHandler {
	/**
	 * The filters passed on to the audit trail when they hold a value, in this order.
	 */
	private const PASSED_FILTERS = ['action', 'user', 'date_from', 'date_to'];

	/**
	 * Constructor
	 *
	 * @param AuditTrailMapperInterface $auditTrailMapper Audit trail mapper
	 * @param LoggerInterface $logger PSR-3 logger
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $auditTrailMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get audit logs for an object
	 *
	 * Retrieves all audit trail entries for a specific object with optional filters.
	 *
	 * @param string $uuid Object UUID
	 * @param array $filters Optional filters for logs
	 *
	 * @return \OCA\OpenRegister\Db\AuditTrail[] Array of audit log entries
	 *
	 * @throws \Exception If retrieval fails
	 *
	 * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function getLogs(string $uuid, array $filters = []): array {
		$this->logRequest(uuid: $uuid, filters: $filters);

		try {
			return $this->fetchLogs(uuid: $uuid, filters: $filters);
		} catch (\Exception $e) {
			$this->logFailure(uuid: $uuid, exception: $e);
			throw $e;
		}//end try
	}//end getLogs()

	/**
	 * Log that an object's audit trail is asked for.
	 *
	 * @param string $uuid    Object UUID
	 * @param array  $filters Optional filters for logs
	 *
	 * @return void
	 */
	private function logRequest(string $uuid, array $filters): void {
		$this->logger->debug(
			message: '[AuditHandler] Getting logs for object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'filters' => $filters,
			]
		);
	}//end logRequest()

	/**
	 * Fetch an object's audit trail, newest first, and log how many entries were found.
	 *
	 * @param string $uuid    Object UUID
	 * @param array  $filters Optional filters for logs
	 *
	 * @return \OCA\OpenRegister\Db\AuditTrail[] Array of audit log entries
	 *
	 * @psalm-return array<\OCA\OpenRegister\Db\AuditTrail>
	 */
	private function fetchLogs(string $uuid, array $filters): array {
		$auditFilters = $this->prepareFilters(uuid: $uuid, filters: $filters);
		$logs         = $this->auditTrailMapper->findTrail(query: ListQuery::unbounded(filters: $auditFilters, sort: ['created' => 'DESC']));

		$this->logger->info(
			message: '[AuditHandler] Logs retrieved successfully',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'log_count' => count($logs),
			]
		);

		return $logs;
	}//end fetchLogs()

	/**
	 * Log a failed audit trail read.
	 *
	 * @param string     $uuid      Object UUID
	 * @param \Exception $exception The failure
	 *
	 * @return void
	 */
	private function logFailure(string $uuid, \Exception $exception): void {
		$this->logger->error(
			message: '[AuditHandler] Failed to get logs',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'error' => $exception->getMessage(),
			]
		);
	}//end logFailure()

	/**
	 * Prepare filters for audit trail query
	 *
	 * @param string $uuid Object UUID
	 * @param array $filters Raw filters
	 *
	 * @return array Prepared filters for audit trail query.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
	 */
	private function prepareFilters(string $uuid, array $filters): array {
		// Start with object UUID filter, then the filters a caller may narrow by, when given.
		$auditFilters = ['object_uuid' => $uuid];
		foreach (self::PASSED_FILTERS as $key) {
			if (empty($filters[$key]) === false) {
				$auditFilters[$key] = $filters[$key];
			}
		}

		// Add ordering.
		$auditFilters['order_by'] = $filters['order_by'] ?? 'created_at';
		$auditFilters['order'] = $filters['order'] ?? 'DESC';

		return $auditFilters;
	}//end prepareFilters()
}//end class
