<?php

/**
 * OpenRegister Schema Import — ProviderImportRequest.
 *
 * One import request against a provider: the reference inside it and the
 * options the wizard sent (include list, reference plan, slug, title,
 * target register).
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

/**
 * A provider reference plus the import options.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
final class ProviderImportRequest {
	/**
	 * Constructor.
	 *
	 * @param SourceReference $source  The provider and the reference.
	 * @param ImportOptions   $options The include list, reference plan, slug, title and target register.
	 */
	public function __construct(
		public readonly SourceReference $source,
		public readonly ImportOptions $options,
	) {
	}//end __construct()
}//end class
