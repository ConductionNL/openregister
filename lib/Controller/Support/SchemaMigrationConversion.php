<?php

/**
 * OpenRegister schema migration conversion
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

use OCA\OpenRegister\Service\Schema\PropertyConversionServiceInterface;
use OCA\OpenRegister\Service\Schema\RenameReferenceWarnings;

/**
 * The optional property conversions and rename warnings of a schema migration.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SchemaMigrationConversion {
	/**
	 * Bundle the services.
	 *
	 * @param PropertyConversionServiceInterface|null $conversions    Publishes and previews a property type change.
	 * @param RenameReferenceWarnings|null            $renameWarnings Names what a rename leaves pointing at the old name.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		public readonly ?PropertyConversionServiceInterface $conversions = null,
		public readonly ?RenameReferenceWarnings $renameWarnings = null,
	) {
	}//end __construct()
}//end class
