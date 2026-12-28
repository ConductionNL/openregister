<?php

/**
 * OpenRegister schema migration services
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

use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaRevalidatorInterface;

/**
 * The revalidation and migration services of a schema migration.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaMigrationServices {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaRevalidatorInterface      $revalidationService Revalidation engine.
	 * @param SchemaMigrationServiceInterface $migrationService    Migration engine.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		public readonly SchemaRevalidatorInterface $revalidationService,
		public readonly SchemaMigrationServiceInterface $migrationService,
	) {
	}//end __construct()
}//end class
