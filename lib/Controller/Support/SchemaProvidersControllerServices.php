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
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The services of the schema providers API.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class SchemaProvidersControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaProviderStore   $store          The provider store.
	 * @param ProviderImportService $providerImport Probe and browse per provider.
	 * @param ProviderPreview       $preview        One reference mapped through the guard rails, never written.
	 * @param IUserSession          $userSession    The session (admin check on the open list).
	 * @param IGroupManager         $groupManager   The group manager (admin check on the open list).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function __construct(
		public readonly SchemaProviderStore $store,
		public readonly ProviderImportService $providerImport,
		public readonly ProviderPreview $preview,
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
	) {
	}//end __construct()
}//end class
