<?php

/**
 * Core port: reading the connected sources Core serves objects from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;

/**
 * What Core reads of the connected sources that Integrations owns.
 *
 * Core declares it; Integrations implements it (Db/ConnectedSources over the
 * source mapper), so Core never references the Integrations source store.
 */
interface ConnectedSourcesInterface {

	/**
	 * Resolve one source by id or uuid as a system capability lookup.
	 *
	 * @param string $sourceId The numeric id or the uuid of the source.
	 *
	 * @return SourceInterface|null The source, or null when there is none.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function forSystem(string $sourceId): ?SourceInterface;

	/**
	 * The connected sources one list query asks for, as the current reader sees them.
	 *
	 * @param ListQuery $query The limit, offset and column filters.
	 *
	 * @return SourceInterface[]
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function connectedSources(ListQuery $query): array;
}//end interface
