<?php

/**
 * FlowCatalogueInterface: one role of FlowServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Find flows: a filtered page, a count, one by uuid, and the flows shared with the caller.
 *
 * A role of {@see \OCA\OpenRegister\Service\Flow\FlowServiceInterface}, which extends it.
 */
interface FlowCatalogueInterface {

	/**
	 * List the caller's flows, newest first.
	 *
	 * @param string|null  $app             Restrict to one owning app id.
	 * @param string|null  $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 * @param boolean|null $enabled         Restrict to enabled or disabled flows.
	 * @param integer      $limit           Page size.
	 * @param integer      $offset          Page offset.
	 *
	 * @return array<int, Flow> The flows visible to the caller.
	 */
	public function findAll(?string $app = null, ?string $applicationSlug = null, ?bool $enabled = null, int $limit = 100, int $offset = 0): array;

	/**
	 * Count the flows visible to the caller.
	 *
	 * @param string|null $app             Restrict to one owning app id.
	 * @param string|null $applicationSlug Restrict to one OpenBuild virtual-app slug.
	 *
	 * @return integer The number of matching flows.
	 */
	public function count(?string $app = null, ?string $applicationSlug = null): int;

	/**
	 * Load one flow the caller is allowed to see.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 */
	public function find(string $uuid): Flow;

	/**
	 * The flows shared with the caller, not their own.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\ListQuery $query The page.
	 *
	 * @return array<int, Flow>
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function sharedWithCaller(\OCA\OpenRegister\Kernel\Contracts\ListQuery $query): array;

	/**
	 * List the caller's flows in their active organisation, newest first.
	 *
	 * @param \OCA\OpenRegister\Kernel\Contracts\ListQuery $query The page, and the `app`, `applicationSlug` and `enabled` filters.
	 *
	 * @return array<int, Flow> The flows visible to the caller.
	 */
	public function listFlows(\OCA\OpenRegister\Kernel\Contracts\ListQuery $query): array;

	/**
	 * The caller's active organisation, or null when none resolves.
	 *
	 * @return string|null The organisation uuid.
	 */
	public function activeOrganisation(): ?string;
}//end interface
