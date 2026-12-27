<?php

/**
 * OpenRegister Schema Import — where a referenced document comes from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;

/**
 * Reads the document a resolved reference URL names (a fragment names a local definition).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
interface ReferenceSource {

	/**
	 * The decoded document at a resolved reference URL.
	 *
	 * @param SchemaProvider $provider The provider the reference belongs to.
	 * @param string         $url      The resolved URL, optionally with a #/$defs/X fragment.
	 *
	 * @return RefDocument The document and the URL it came from.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function document(SchemaProvider $provider, string $url): RefDocument;

}//end interface
