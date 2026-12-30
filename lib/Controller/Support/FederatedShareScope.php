<?php

/**
 * The findAll scope of a federated share and the serve context it sets
 *
 * The scope config (the object-scope uuid filter and a query share's filters)
 * and the register and schema context a share is served in. Split out of
 * FederatedShareReach, so the page reader and the write-target checks depend
 * on this instead of on the single-object reach guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The scope config and serve context of a federated share.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareScope {

	/**
	 * The object service the serve context is set on.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller's collaborators.
	 */
	public function __construct(FederationControllerServices $services) {
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * Build the ObjectService findAll config for a share's scope.
	 *
	 * @param FederatedShare $share The share being served.
	 *
	 * @return array<string, mixed> The findAll config (filters + scope narrowing).
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function scopeConfig(FederatedShare $share): array {
		/*
		 * Register/schema are set as ObjectService CONTEXT (setServeContext), not
		 * as domain filters: a magic table's system columns are underscore-prefixed
		 * (_register/_schema/_organisation), so they are not valid domain filters.
		 * The organisation + confidentiality guards run in PHP (applyShareVisibility).
		 */

		$filters = $this->objectScopeFilters(share: $share);

		if ($share->getScope() === 'query' && is_array($share->getQueryFilter()) === true) {
			$filters = array_merge($filters, $share->getQueryFilter());
			// ObjectService takes these two as its context, which would move the search off the share's own target.
			unset($filters['register'], $filters['schema']);
		}

		return ['filters' => $filters];
	}//end scopeConfig()

	/**
	 * The uuid filter of an object-scope share; none for any other scope or without an object URI.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return array<string, string> The filters.
	 */
	private function objectScopeFilters(FederatedShare $share): array {
		if ($share->getScope() === 'object' && $share->getObjectUri() !== null && $share->getObjectUri() !== '') {
			// The objectUri stores the object uuid for an object-scope share.
			return ['uuid' => self::uuidFromUri(uri: $share->getObjectUri())];
		}

		return [];
	}//end objectScopeFilters()

	/**
	 * Set the register/schema context on ObjectService for a share.
	 *
	 * `setRegister()` / `setSchema()` resolve a slug or uuid through the
	 * mappers, so a share naming a register or schema that has since been
	 * deleted throws rather than returning null. The only caller wraps this in
	 * its own try/catch; declaring it here so that is a documented contract
	 * rather than an accident of where the call happens to sit.
	 *
	 * @param FederatedShare $share The share being served.
	 *
	 * @return void
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the share names a register or schema that no longer exists.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function setServeContext(FederatedShare $share): void {
		if ($share->getRegister() !== null && $share->getRegister() !== '') {
			$this->objectService->setRegister(register: $share->getRegister());
		}

		if ($share->getSchema() !== null && $share->getSchema() !== '') {
			$this->objectService->setSchema(schema: $share->getSchema());
		}
	}//end setServeContext()

	/**
	 * Extract the trailing uuid from a canonical object uri (or return it as-is).
	 *
	 * @param string $uri The object uri or uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public static function uuidFromUri(string $uri): string {
		$parts = explode('/', rtrim($uri, '/'));
		return (string)end($parts);
	}//end uuidFromUri()
}//end class
