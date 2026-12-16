<?php

/**
 * Integrations adapter of the Core connected-sources port.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;

/**
 * Serves Core's connected-sources port from the Integrations source mapper.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class ConnectedSources implements ConnectedSourcesInterface {

	/**
	 * Constructor.
	 *
	 * @param SourceMapperInterface $sourceMapper The Integrations source store.
	 */
	public function __construct(
		private readonly SourceMapperInterface $sourceMapper,
	) {
	}//end __construct()

	/**
	 * Resolve one source by id or uuid as a system capability lookup.
	 *
	 * @param string $sourceId The numeric id or the uuid of the source.
	 *
	 * @return SourceInterface|null The source, or null when there is none.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no source matches.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function forSystem(string $sourceId): ?SourceInterface {
		return $this->sourceMapper->findForSystem(sourceId: $sourceId);
	}//end forSystem()

	/**
	 * The connected sources one list query asks for, as the current reader sees them.
	 *
	 * @param ListQuery $query The limit, offset and column filters.
	 *
	 * @return SourceInterface[]
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function connectedSources(ListQuery $query): array {
		return $this->sourceMapper->findList(query: $query);
	}//end connectedSources()
}//end class
