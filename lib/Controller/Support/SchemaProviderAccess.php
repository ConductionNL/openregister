<?php

/**
 * OpenRegister schema providers controller services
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;

/**
 * The provider store and the signed-in user of the schema providers API.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class SchemaProviderAccess {
	/**
	 * Bundle the store and the session.
	 *
	 * @param SchemaProviderStore $store     The provider store.
	 * @param SessionPrincipal    $principal The session and group manager (admin check, user id).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function __construct(
		public readonly SchemaProviderStore $store,
		public readonly SessionPrincipal $principal,
	) {
	}//end __construct()
}//end class
