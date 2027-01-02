<?php

/**
 * ImportHandlerRuntime: where an import keeps its files and what it logs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Psr\Log\LoggerInterface;

/**
 * The app data path and the logger an import runs with, the part of
 * {@see ImportHandlerServices} that comes from the app rather than the
 * import's own records and steps.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportHandlerRuntime {

	/**
	 * Describe the runtime.
	 *
	 * @param string          $appDataPath The app data path.
	 * @param LoggerInterface $logger      The logger.
	 */
	public function __construct(
		public readonly string $appDataPath,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
