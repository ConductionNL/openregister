<?php

/**
 * OpenRegister Processing Log Lookups
 *
 * The two read-only lookups a processing-log entry is built from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;

/**
 * What the processing log reads before it writes an entry: the schema and
 * register annotations that say whether a read is logged, and the processing
 * activities an entry is attributed to.
 *
 * @psalm-immutable
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
final class ProcessingLogLookups {
	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface       $catalog    Schema and register annotation readers (register inheritance).
	 * @param VerwerkingsactiviteitMapperInterface $activities Activity resolver and fallback seed.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly RegisterSchemaCatalogInterface $catalog,
		public readonly VerwerkingsactiviteitMapperInterface $activities,
	) {
	}//end __construct()
}//end class
