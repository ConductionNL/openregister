<?php

/**
 * Turns an object-action selection into the selection a bulk job is created for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use Throwable;

/**
 * Names the objects, register and schema a bulk job runs over.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */
class ObjectActionBulkSelection {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers Resolves the register the caller named.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
	) {
	}//end __construct()

	/**
	 * The bulk job's selection for these objects.
	 *
	 * @param ObjectActionSelection $selection The selection, its schema, and the register as named.
	 *
	 * @return BulkJobSelection
	 */
	public function of(ObjectActionSelection $selection): BulkJobSelection {
		return new BulkJobSelection(
			criteria: ['ids' => $selection->ids],
			registerId: $this->registerId(register: $selection->register),
			schemaId: $selection->schema->getId()
		);
	}//end of()

	/**
	 * The register's id, or null when the name resolves to none.
	 *
	 * @param string $register The register's id or slug.
	 *
	 * @return int|null The id.
	 */
	private function registerId(string $register): ?int {
		try {
			return $this->registers->find($register, _multitenancy: false, _rbac: false)->getId();
		} catch (Throwable) {
			return null;
		}
	}//end registerId()
}//end class
