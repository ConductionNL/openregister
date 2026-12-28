<?php

/**
 * LogServiceInterface: what the audit trail controller, its helpers and the audit export job use of LogService.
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
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Reading, counting, masking and exporting audit trail entries.
 *
 * Callers type against this interface and resolve it from the container; the
 * Compliance bindings bind it to LogService.
 */
interface LogServiceInterface {

	/**
	 * The audit trail entries of one object in a register and schema.
	 *
	 * @param string               $register The register id or slug.
	 * @param string               $schema   The schema id or slug.
	 * @param string               $id       The object id, uuid or slug.
	 * @param array<string, mixed> $config   limit, offset, page, filters, sort, search.
	 *
	 * @return \OCA\OpenRegister\Db\AuditTrail[] The entries.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If no such object exists in the register and schema.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If the identifier is a slug two objects hold.
	 */
	public function getLogs(string $register, string $schema, string $id, array $config = []): array;

	/**
	 * The number of audit trail entries of one object in a register and schema.
	 *
	 * @param string               $register The register id or slug.
	 * @param string               $schema   The schema id or slug.
	 * @param string               $id       The object id, uuid or slug.
	 * @param array<string, mixed> $config   filters, search.
	 *
	 * @return integer The count.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If no such object exists in the register and schema.
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If the identifier is a slug two objects hold.
	 */
	public function count(string $register, string $schema, string $id, array $config = []): int;

	/**
	 * Every audit trail entry, paged and filtered.
	 *
	 * @param array<string, mixed> $config limit, offset, filters, sort, search.
	 *
	 * @return \OCA\OpenRegister\Db\AuditTrail[] The entries.
	 */
	public function getAllLogs(array $config = []): array;

	/**
	 * The number of audit trail entries matching the filters.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return integer The count.
	 */
	public function countAllLogs(array $filters = []): int;

	/**
	 * One audit trail entry.
	 *
	 * @param integer $id The audit trail id.
	 *
	 * @return mixed The entry.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the entry does not exist.
	 */
	public function getLog(int $id);

	/**
	 * The entries with every explicitly revealed value masked.
	 *
	 * @param array<int, mixed> $entries Audit entries (AuditTrail entities or arrays).
	 *
	 * @return array<int, mixed> The entries; a masked one as an array.
	 */
	public function maskExplicitReveal(array $entries): array;

	/**
	 * Export the audit trail entries matching the config as a file.
	 *
	 * @param string               $format One of csv, json, xml, txt.
	 * @param array<string, mixed> $config Filters and includeChanges, includeMetadata.
	 *
	 * @return (bool|string)[] The file: content, filename, contentType.
	 *
	 * @throws \InvalidArgumentException If the format is not supported.
	 */
	public function exportLogs(string $format, array $config = []): array;

	/**
	 * Export the given audit trail rows as a file.
	 *
	 * @param string                                       $format One of csv, json, xml, txt.
	 * @param array<int, \OCA\OpenRegister\Db\AuditTrail> $logs   The rows.
	 * @param array<string, mixed>                         $config includeChanges, includeMetadata.
	 *
	 * @return array{content: string, filename: string, contentType: string} The file.
	 *
	 * @throws \InvalidArgumentException If the format is not supported.
	 */
	public function exportRows(string $format, array $logs, array $config = []): array;
}//end interface
