<?php

/**
 * OpenRegister GroupRightsTargets
 *
 * The stored group-rights declarations of every app, and the live registers
 * and schemas they name (REQ-RAH-003).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Reads what GroupRightsReconciler repairs: each app's stored declaration
 * (its groups and the rights it gives them, runtime rules included) and the
 * live registers and schemas of that app the declaration lists.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */
class GroupRightsTargets {

	/**
	 * Constructor.
	 *
	 * @param GroupDeclarationSources $sources Live registers, live schemas and stored declarations.
	 * @param RuntimeGroupRights      $runtime The rules apps declare at runtime (REQ-RPG-001).
	 */
	public function __construct(
		private readonly GroupDeclarationSources $sources,
		private readonly RuntimeGroupRights $runtime,
	) {
	}//end __construct()

	/**
	 * The live registers and schemas of an app that its declaration lists.
	 *
	 * A schema is looked up by its slug within the app, so a same-slug schema
	 * of another app is never touched; a register likewise by slug and app.
	 *
	 * @param string                                                     $appId  The app.
	 * @param array<string, array<string, array<string, list<mixed>>>>   $rights The declared rights.
	 *
	 * @return list<array{kind: string, slug: string, entity: Register|Schema}>
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function liveOwners(string $appId, array $rights): array {
		return array_merge(
			$this->liveSchemas(appId: $appId, slugs: array_keys($rights['schemas'] ?? [])),
			$this->liveRegisters(appId: $appId, slugs: array_map('strval', array_keys($rights['registers'] ?? [])))
		);
	}//end liveOwners()

	/**
	 * The live schemas of an app with the declared slugs, each looked up within the app.
	 *
	 * @param string       $appId The app.
	 * @param list<mixed>  $slugs The declared schema slugs.
	 *
	 * @return list<array{kind: string, slug: string, entity: Schema}>
	 */
	private function liveSchemas(string $appId, array $slugs): array {
		$owners = [];
		foreach ($slugs as $slug) {
			$schema = $this->sources->schemaMapper->findByApplicationAndSlug((string)$slug, $appId);
			if ($schema !== null) {
				$owners[] = ['kind' => 'schema', 'slug' => (string)$slug, 'entity' => $schema];
			}
		}

		return $owners;
	}//end liveSchemas()

	/**
	 * The live registers of an app whose lower-cased slug is declared.
	 *
	 * @param string   $appId The app.
	 * @param string[] $slugs The declared register slugs.
	 *
	 * @return list<array{kind: string, slug: string, entity: Register}>
	 */
	private function liveRegisters(string $appId, array $slugs): array {
		if ($slugs === []) {
			return [];
		}

		$owners = [];
		foreach ($this->sources->registerMapper->findAll(_multitenancy: false) as $register) {
			$slug = strtolower((string)$register->getSlug());
			if ($register->getApplication() === $appId && in_array($slug, $slugs, true) === true) {
				$owners[] = ['kind' => 'register', 'slug' => $slug, 'entity' => $register];
			}
		}

		return $owners;
	}//end liveRegisters()

	/**
	 * Each app's stored declaration: its groups and the rights it gives them.
	 *
	 * @return array<string, array{groups: string[], rights: array<string, mixed>}> App id => declaration.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function storedDeclarations(): array {
		$config = $this->sources->appConfig;
		$declarations = [];
		foreach ($config->getKeys('openregister') as $key) {
			if (str_starts_with($key, DeclaredGroupRights::PREFIX) === false) {
				continue;
			}

			$appId = substr($key, strlen(DeclaredGroupRights::PREFIX));
			$declaration = $this->storedDeclaration(appId: $appId, key: $key);
			if ($declaration !== null) {
				$declarations[$appId] = $declaration;
			}
		}

		return $declarations;
	}//end storedDeclarations()

	/**
	 * One app's stored declaration, or null when its rights or groups are missing or malformed.
	 *
	 * @param string $appId The app.
	 * @param string $key   The app config key holding its rights.
	 *
	 * @return array{groups: string[], rights: array<string, mixed>}|null The declaration.
	 */
	private function storedDeclaration(string $appId, string $key): ?array {
		$config = $this->sources->appConfig;
		$rights = json_decode($config->getValueString('openregister', $key, ''), true);
		$managed = $this->storedGroups(appId: $appId);
		if ($appId === '' || is_array($rights) === false || $managed === null) {
			return null;
		}

		return [
			'groups' => $managed,
			'rights' => $this->runtime->addTo(
				appId: $appId,
				rights: ['schemas' => ($rights['schemas'] ?? []), 'registers' => ($rights['registers'] ?? [])],
				managed: $managed
			),
		];
	}//end storedDeclaration()

	/**
	 * The string groups an app stored as its declared groups, or null when none are stored.
	 *
	 * @param string $appId The app.
	 *
	 * @return string[]|null The groups.
	 */
	private function storedGroups(string $appId): ?array {
		$groups = json_decode($this->sources->appConfig->getValueString('openregister', GroupReconciler::DECLARED_GROUPS_PREFIX . $appId, '[]'), true);
		if (is_array($groups) === false || $groups === []) {
			return null;
		}

		return array_values(array_filter($groups, 'is_string'));
	}//end storedGroups()

}//end class
