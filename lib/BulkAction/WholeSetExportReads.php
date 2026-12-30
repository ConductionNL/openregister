<?php

/**
 * WholeSetExportReads — what the whole-set extract reads about a row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  BulkAction
 * @package   OCA\OpenRegister\BulkAction
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Export\ExportProfileServiceInterface;
use OCA\OpenRegister\Service\Export\ExportRightServiceInterface;

/**
 * The collaborators {@see ExportWholeSetAction} reads with: the profile, the
 * row's schema, and whether the actor may export the row.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class WholeSetExportReads {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ExportProfileServiceInterface $profiles     Profile lookups and scope.
	 * @param SchemaMapperInterface         $schemaMapper Schema lookups for the per-schema file.
	 * @param ExportRightServiceInterface            $rightService The export verb.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ExportProfileServiceInterface $profiles,
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly ExportRightServiceInterface $rightService,
	) {
	}//end __construct()
}//end class
