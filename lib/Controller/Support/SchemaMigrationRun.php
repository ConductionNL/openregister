<?php

/**
 * OpenRegister schema migration run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Schema\SchemaObjectReaderInterface;

/**
 * How a schema migration runs: revalidation, migration and the object reader.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaMigrationRun {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaMigrationServices     $services     The revalidation and migration services.
	 * @param SchemaObjectReaderInterface $objectReader Locates a schema's register and reads its stored values.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		public readonly SchemaMigrationServices $services,
		public readonly SchemaObjectReaderInterface $objectReader,
	) {
	}//end __construct()
}//end class
