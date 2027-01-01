<?php

/**
 * ExportDeclaredScopes
 *
 * The OAuth2 scopes an export declares for the groups its registers and schemas name.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Core\DeclaredGroupCollectorInterface;

/**
 * Attaches one scope per provisionable group, plus `admin` and, when named, `public`.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ExportDeclaredScopes {
	/**
	 * Constructor.
	 *
	 * @param DeclaredGroupCollectorInterface $collector Reads the group ids the export declares.
	 */
	public function __construct(
		private readonly DeclaredGroupCollectorInterface $collector,
	) {
	}//end __construct()

	/**
	 * Attach the declared-group scope map to an exported configuration document.
	 *
	 * Group ids come from the exported registers and schemas themselves, so the
	 * map can never drift from the authorization blocks it accompanies. Reserved
	 * principals are re-added for parity with {@see \OCA\OpenRegister\Service\OasService}:
	 * `admin` is always a valid scope, and `public` is emitted only when the
	 * configuration actually grants anonymous access.
	 *
	 * @param array<string, mixed> $openApiSpec The assembled export document.
	 *
	 * @return array<string, mixed> The document with `components.securitySchemes` populated.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function attach(array $openApiSpec): array {
		$scopes = [];
		foreach ($this->scopeNames(openApiSpec: $openApiSpec) as $group) {
			$scopes[$group] = $this->describeScope(group: $group);
		}

		$openApiSpec['components']['securitySchemes']['oauth2']['flows']['authorizationCode']['scopes'] = $scopes;

		return $openApiSpec;
	}//end attach()

	/**
	 * The scope names of an exported document: admin, its provisionable groups and public when named.
	 *
	 * @param array<string, mixed> $openApiSpec The assembled export document.
	 *
	 * @return array<int, string> The scope names, admin first.
	 */
	private function scopeNames(array $openApiSpec): array {
		$collector = $this->collector;

		$raw = array_merge(
			$collector->fromAuthorizationOwners(owners: ($openApiSpec['components']['registers'] ?? [])),
			$collector->fromSchemaDefinitions(schemas: ($openApiSpec['components']['schemas'] ?? []))
		);

		$groups = $collector->provisionable(groups: $raw);

		// `admin` always has access to every operation; `public` only appears when
		// the configuration itself named it as a principal.
		$scopeNames = array_merge(['admin'], $groups);
		if (in_array('public', $raw, true) === true) {
			$scopeNames[] = 'public';
		}

		return $scopeNames;
	}//end scopeNames()

	/**
	 * Human-readable description for one OAuth2 scope.
	 *
	 * Mirrors {@see \OCA\OpenRegister\Service\OasService::getScopeDescription()} so
	 * an exported configuration and a generated API spec describe the same group
	 * identically.
	 *
	 * @param string $group The Nextcloud group id.
	 *
	 * @return string The scope description.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function describeScope(string $group): string {
		if ($group === 'admin') {
			return 'Full administrative access';
		}

		if ($group === 'public') {
			return 'Public (unauthenticated) access';
		}

		return 'Access for ' . $group . ' group';
	}//end describeScope()
}//end class
