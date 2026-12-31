<?php

/**
 * FederatedSharePage: one page of the objects a share serves.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FederatedShare;

/**
 * Reads one page of the objects in a share's scope, in the share's serve context,
 * without RBAC or the organisation filter: the share's scope is the boundary.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedSharePage {
	/**
	 * A share's scope config; it sets the serve context on the shared object service.
	 *
	 * @var FederatedShareScope
	 */
	private readonly FederatedShareScope $scope;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller services.
	 *
	 * @return void
	 */
	public function __construct(private readonly FederationControllerServices $services) {
		$this->scope = new FederatedShareScope(services: $services);
	}//end __construct()

	/**
	 * One page of the objects in a share's scope, before share visibility is applied.
	 *
	 * @param FederatedShare                                $share The accepted share.
	 * @param array{limit: int, offset: int, search: mixed} $page  The page size, the number of objects to skip and the
	 *                                                             request's search term (null or empty searches nothing).
	 *
	 * @return array The objects findAll returned.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the share names a register or schema that no longer exists.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function served(FederatedShare $share, array $page): array {
		$this->scope->setServeContext(share: $share);
		return $this->services->objectService->findAll(
			config: $this->pageConfig(share: $share, page: $page),
			_rbac: false,
			_multitenancy: false
		);
	}//end served()

	/**
	 * The findAll config for one page of a share's objects: its scope plus the paging and search.
	 *
	 * @param FederatedShare                                $share The accepted share.
	 * @param array{limit: int, offset: int, search: mixed} $page  The page size, the number of objects to skip and the
	 *                                                             request's search term.
	 *
	 * @return array<string, mixed> The config for ObjectService::findAll().
	 */
	private function pageConfig(FederatedShare $share, array $page): array {
		$config           = $this->scope->scopeConfig(share: $share);
		$config['limit']  = $page['limit'];
		$config['offset'] = $page['offset'];
		$search           = $page['search'];

		if ($search !== null && $search !== '') {
			$config['search'] = (string) $search;
		}

		return $config;
	}//end pageConfig()
}//end class
