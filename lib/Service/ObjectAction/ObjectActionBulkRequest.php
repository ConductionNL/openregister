<?php

/**
 * Turns an action selection into the request a bulk job is created from.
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
use OCA\OpenRegister\Service\BulkJob\BulkJobActionCall;
use OCA\OpenRegister\Service\BulkJob\BulkJobRequest;
use OCA\OpenRegister\Service\BulkJob\BulkJobSelection;
use Throwable;

/**
 * Builds the bulk job request for a selection: its ids, the register
 * resolved to its id, and the schema's id.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */
class ObjectActionBulkRequest {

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
	 * The request that makes this call on every selected object, as this actor.
	 *
	 * @param ObjectActionSelection $selection The selection, its schema, and the register as named.
	 * @param BulkJobActionCall     $call      The run-action call each member gets.
	 * @param string                $actorUid  The person starting it.
	 *
	 * @return BulkJobRequest The request.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
	 */
	public function build(ObjectActionSelection $selection, BulkJobActionCall $call, string $actorUid): BulkJobRequest {
		return new BulkJobRequest(
			call: $call,
			selection: new BulkJobSelection(
				criteria: ['ids' => $selection->ids],
				registerId: $this->registerId(register: $selection->register),
				schemaId: $selection->schema->getId()
			),
			actorUid: $actorUid,
			justification: null
		);
	}//end build()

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
