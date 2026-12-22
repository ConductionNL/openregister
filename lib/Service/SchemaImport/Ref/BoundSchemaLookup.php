<?php

/**
 * OpenRegister Schema Import — finds the local schema an upstream URL was already imported as.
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

/**
 * Answers which local schema slug carries an upstream URL as importSource.upstream.url or as source.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
interface BoundSchemaLookup {

	/**
	 * The slug of the local schema imported from this URL, or null.
	 *
	 * @param string $url The resolved upstream URL.
	 *
	 * @return string|null The slug, or null when none exists.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function slugForUpstreamUrl(string $url): ?string;

}//end interface
