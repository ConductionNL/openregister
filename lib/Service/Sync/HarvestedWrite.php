<?php

/**
 * OpenRegister Harvested Write
 *
 * The object a resolution writes and the local object it overwrites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The payload use-harvested or merge writes, and the local object it overwrites (null to create one).
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final readonly class HarvestedWrite {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $payload The object to write.
	 * @param ObjectEntity|null    $local   The local object it overwrites, or null to create one.
	 */
	public function __construct(
		public array $payload,
		public ?ObjectEntity $local,
	) {
	}//end __construct()
}//end class
