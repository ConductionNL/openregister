<?php

/**
 * OpenRegister Schema Import — GgmUploadImport.
 *
 * Imports a GGM objecttype from an uploaded export, read through the GGM
 * importer with the GGM preset provider. The snapshot retirement (task 1.9)
 * removes this path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * The GGM upload import path.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class GgmUploadImport {
	/**
	 * Constructor.
	 *
	 * @param PresetDialectAliases $aliases Resolves the GGM preset provider.
	 */
	public function __construct(
		private readonly PresetDialectAliases $aliases = new PresetDialectAliases(),
	) {
	}//end __construct()

	/**
	 * Import a GGM objecttype from an uploaded export (normalised intermediate).
	 *
	 * @param GgmUpload     $upload  The normalised GGM intermediate, the objecttype id/name to import and a provenance label.
	 * @param ImportOptions $options Import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the objecttype is unknown to the upload.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GgmSnapshot is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function import(GgmUpload $upload, ImportOptions $options): ImportedSchema {
		$importer = new GgmImporter(GgmSnapshot::fromNormalised($upload->normalised), $upload->sourceLabel);
		return $importer->import($this->aliases->providerFor(dialect: DialectDetector::DIALECT_GGM), $upload->reference, $options);
	}//end import()
}//end class
