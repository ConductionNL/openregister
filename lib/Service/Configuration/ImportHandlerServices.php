<?php

/**
 * OpenRegister ImportHandlerServices
 *
 * Everything the configuration import handler injects besides its schema catalog.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * The records, schema steps, object service, data path and logger an import works with.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportHandlerServices {
	/**
	 * The app data path.
	 *
	 * @var string
	 */
	public readonly string $appDataPath;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Bundle the services.
	 *
	 * @param ConfigurationImportRecords $records       The configuration rows, mappings, version keys and import jobs.
	 * @param SchemaImportSteps          $schemaSteps   The optional shape check, shipped guard and install of a schema.
	 * @param ObjectOperationsInterface  $objectService The object service.
	 * @param ImportHandlerRuntime       $runtime       The app data path and the logger.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ConfigurationImportRecords $records,
		public readonly SchemaImportSteps $schemaSteps,
		public readonly ObjectOperationsInterface $objectService,
		ImportHandlerRuntime $runtime,
	) {
		$this->appDataPath = $runtime->appDataPath;
		$this->logger      = $runtime->logger;
	}//end __construct()
}//end class
