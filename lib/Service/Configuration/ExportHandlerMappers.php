<?php

/**
 * OpenRegister export handler mappers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * The stores a configuration export reads its schemas, registers, objects and configurations from.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportHandlerMappers {
	/**
	 * Bundle the mappers.
	 *
	 * @param SchemaMapperInterface        $schemas        The schema mapper.
	 * @param RegisterMapperInterface      $registers      The register mapper.
	 * @param ObjectReaderInterface        $objects        The object store.
	 * @param ConfigurationMapperInterface $configurations The configuration mapper.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly RegisterMapperInterface $registers,
		public readonly ObjectReaderInterface $objects,
		public readonly ConfigurationMapperInterface $configurations,
	) {
	}//end __construct()
}//end class
