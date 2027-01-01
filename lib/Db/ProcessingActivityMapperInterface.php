<?php

/**
 * ProcessingActivityMapperInterface: the part of ProcessingActivityMapper that the verwerkingsactiviteiten controller uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\RetainingActivityResolverInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The methods of ProcessingActivityMapper that callers outside its component use.
 * Callers depend on this interface, not on the class. Core callers ask the
 * narrower RetainingActivityResolverInterface, which this interface extends.
 */
interface ProcessingActivityMapperInterface extends RetainingActivityResolverInterface {

	/**
	 * Find by primary key.
	 *
	 * @param int $id Primary key.
	 *
	 * @return ProcessingActivity
	 *
	 * @throws DoesNotExistException When no row matches the id.
	 */
	public function find(int $id): ProcessingActivity;

	/**
	 * List all activities, optionally filtered by tenant or status.
	 *
	 * @param string|null $organisationId Optional multi-tenant filter.
	 * @param string|null $status Optional status filter.
	 *
	 * @return ProcessingActivity[]
	 */
	public function findAll(?string $organisationId = null, ?string $status = null): array;

	/**
	 * Find by short readable code.
	 *
	 * @param string $code The activity code.
	 *
	 * @return ProcessingActivity|null Null when no row matches.
	 */
	public function findByCode(string $code): ?ProcessingActivity;

	/**
	 * Insert with vocabulary validation.
	 *
	 * Auto-fills `uuid`, `created`, `updated`, and `status` when blank.
	 *
	 * @param ProcessingActivity $entity Entity to insert.
	 *
	 * @return ProcessingActivity Persisted entity with id populated.
	 *
	 * @throws InvalidArgumentException When `legalBasis` is unset/invalid
	 *                                  or `name`/`purpose` are blank.
	 */
	public function insert($entity): ProcessingActivity;

	/**
	 * Update with vocabulary validation. Bumps `updated`.
	 *
	 * @param ProcessingActivity $entity Entity to update.
	 *
	 * @return ProcessingActivity
	 */
	public function update($entity): ProcessingActivity;

	/**
	 * Resolve a `code|uuid` reference to a concrete entity.
	 *
	 * Tries `code` first, falls back to `uuid`. Used by the audit-trail
	 * trigger contract to honour `x-openregister-processing-activity`
	 * annotations regardless of which form operators chose to write.
	 *
	 * @param string $reference The reference string (code or uuid).
	 *
	 * @return ProcessingActivity|null
	 */
	#[\Override]
	public function resolveReference(string $reference): ?ProcessingActivity;
}//end interface
