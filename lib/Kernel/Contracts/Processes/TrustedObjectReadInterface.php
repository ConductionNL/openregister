<?php
/**
 * TrustedObjectReadInterface: the unscoped object lookup a trusted write needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An object read without RBAC or multitenancy, for an area above Processes that installs example or seed data.
 *
 * The party records implement it (the Processes map binds it to the party service), so a caller reads exactly
 * what it read through the party service before. Never for a request, which reads with its caller's rights.
 *
 * @spec openspec/changes/example-set-install-agrees-with-the-store/specs/example-sets/spec.md
 */
interface TrustedObjectReadInterface {

	/**
	 * The object with that uuid, read without RBAC or multitenancy; null when there is none.
	 *
	 * For a trusted write with no user to read as. Never for a request, which
	 * reads with its caller's rights through `find`.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/changes/example-set-install-agrees-with-the-store/specs/example-sets/spec.md
	 */
	public function findUnscoped(string $uuid): ?ObjectEntity;
}//end interface
