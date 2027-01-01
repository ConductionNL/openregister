<?php

/**
 * OpenRegister deleted store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;

/**
 * Services of the deleted API.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedStore {

	/**
	 * The object entity mapper
	 *
	 * @var MagicMapperInterface
	 */
	public readonly MagicMapperInterface $objectEntityMapper;

	/**
	 * The register mapper
	 *
	 * @var RegisterMapperInterface
	 */
	public readonly RegisterMapperInterface $registerMapper;

	/**
	 * Reads back a destruction record and records a restore
	 *
	 * @var AuditTrailMapperInterface
	 */
	public readonly AuditTrailMapperInterface $auditTrailMapper;

	/**
	 * Resolves the deleted list's `schema` filter; absent, that filter is refused
	 *
	 * @var SchemaMapperInterface|null
	 */
	public readonly ?SchemaMapperInterface $schemaMapper;

	/**
	 * The destruction-pipeline collaborators (window, right, clock; scope and recorder)
	 *
	 * @var DeletionServiceBundle
	 */
	public readonly DeletionServiceBundle $deletion;

	/**
	 * Bundle the services.
	 *
	 * @param DeletedStoreMappers   $mappers  The object, register, audit and schema mappers.
	 * @param DeletionServiceBundle $deletion The destruction-pipeline collaborators (window, right, clock; scope and recorder)
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(DeletedStoreMappers $mappers, DeletionServiceBundle $deletion) {
		$this->objectEntityMapper = $mappers->objects->objectEntityMapper;
		$this->registerMapper     = $mappers->objects->registerMapper;
		$this->auditTrailMapper   = $mappers->trail->auditTrailMapper;
		$this->schemaMapper       = $mappers->trail->schemaMapper;
		$this->deletion           = $deletion;
	}//end __construct()

	/**
	 * The stored row of an object, deleted or not, with every column.
	 *
	 * @param string $uuid The id or uuid.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function fullDeletedRow(string $uuid): ObjectEntity {
		return $this->objectEntityMapper->find(identifier: $uuid, register: null, schema: null, includeDeleted: true);
	}//end fullDeletedRow()
}//end class
