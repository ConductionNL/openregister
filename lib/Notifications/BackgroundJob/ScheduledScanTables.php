<?php

/**
 * The schemas the scheduled notification scan walks, and the finder it reads their objects with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The two mappers the scan reads, typed against the read roles it needs.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ScheduledScanTables {
	/**
	 * Bundle the mappers.
	 *
	 * @param SchemaMapperInterface      $schemas The schema mapper (the schemas to scan).
	 * @param MagicObjectFinderInterface $objects The magic mapper, read-only (a schema's objects).
	 */
	public function __construct(
		public SchemaMapperInterface $schemas,
		public MagicObjectFinderInterface $objects,
	) {
	}//end __construct()
}//end class
