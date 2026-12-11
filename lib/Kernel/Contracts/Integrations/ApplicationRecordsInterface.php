<?php
/**
 * ApplicationRecordsInterface: the application records the MCP application tool reads and writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Lists, reads, creates, updates and deletes application records.
 *
 * The MCP application tool (Integrations) asks; the application mapper
 * (Configuration) answers through ApplicationMapperInterface, which extends
 * this contract and is bound to it in Configuration's mapper map. The return
 * types name the Kernel application contract, so the tool never names the
 * Configuration entity.
 *
 * @template-covariant TApplication of ApplicationInterface
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/configuration.md
 */
interface ApplicationRecordsInterface {

	/**
	 * The applications of a listing, newest first, filtered to the caller's organisation.
	 *
	 * The listing's limit (unbounded for all rows), offset and equality
	 * filters apply; its sort and search do not.
	 *
	 * @param ListQuery $query The listing.
	 *
	 * @return TApplication[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<TApplication>
	 */
	public function findAllBy(ListQuery $query): array;

	/**
	 * The number of applications the caller may see.
	 *
	 * @return int Total number of applications
	 *
	 * @throws \Exception If user doesn't have read permission
	 */
	public function countAll(): int;

	/**
	 * One application by its UUID, after the permission and organisation checks.
	 *
	 * @param string $uuid Application UUID (RFC 4122 format)
	 *
	 * @return TApplication The application entity
	 *
	 * @throws DoesNotExistException If application not found with the given UUID
	 * @throws MultipleObjectsReturnedException If multiple applications found (should not happen)
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return TApplication
	 */
	public function findByUuid(string $uuid): ApplicationInterface;

	/**
	 * Create an application from a data array and insert it.
	 *
	 * @param array<string, mixed> $data The application data as key-value pairs
	 *
	 * @return TApplication The created application entity with assigned ID
	 *
	 * @psalm-return TApplication
	 */
	public function createFromArray(array $data): ApplicationInterface;

	/**
	 * Update an application; dispatches ApplicationUpdatedEvent with the old and new state.
	 *
	 * @param Entity $entity Application entity to update
	 *
	 * @return TApplication&Entity The updated application entity
	 *
	 * @throws \Exception If user doesn't have update permission or access to this organisation
	 *
	 * @psalm-return TApplication&Entity
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete an application; dispatches ApplicationDeletedEvent afterwards.
	 *
	 * @param Entity $entity Application entity to delete
	 *
	 * @return TApplication&Entity The deleted application entity
	 *
	 * @throws \Exception If user doesn't have delete permission or access to this organisation
	 *
	 * @psalm-return TApplication&Entity
	 */
	public function delete(Entity $entity): Entity;
}//end interface
