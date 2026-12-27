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
use OCA\OpenRegister\Service\SchemaImport\ProviderSchemaImport;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * The services of the schema providers API, read from its two parts.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
final class SchemaProvidersControllerServices {
	/**
	 * The provider store.
	 *
	 * @var SchemaProviderStore
	 */
	public readonly SchemaProviderStore $store;

	/**
	 * Probe and browse per provider.
	 *
	 * @var ProviderImportService
	 */
	public readonly ProviderImportService $providerImport;

	/**
	 * One reference mapped through the guard rails, never written.
	 *
	 * @var ProviderPreview
	 */
	public readonly ProviderPreview $preview;

	/**
	 * One reference imported as a local schema with its provenance.
	 *
	 * @var ProviderSchemaImport
	 */
	public readonly ProviderSchemaImport $schemaImport;

	/**
	 * The session (admin check, user id).
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * The group manager (admin check).
	 *
	 * @var IGroupManager
	 */
	public readonly IGroupManager $groupManager;

	/**
	 * Read the services from the access and import parts.
	 *
	 * @param SchemaProviderAccess  $access  The store and the session.
	 * @param SchemaProviderImports $imports The probe, browse, preview and import services.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function __construct(SchemaProviderAccess $access, SchemaProviderImports $imports) {
		$this->store          = $access->store;
		$this->userSession    = $access->principal->userSession;
		$this->groupManager   = $access->principal->groupManager;
		$this->providerImport = $imports->providerImport;
		$this->schemaImport   = $imports->schemaImport;
		$this->preview        = $imports->schemaImport->previewer();
	}//end __construct()
}//end class
