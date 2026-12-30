<?php

/**
 * OpenRegister — Declared Group Reconciler
 *
 * Sweeps every declared RBAC group on the instance and creates the ones that do
 * not exist. The temporal peer of import-time provisioning: the importer covers
 * "a configuration was just installed", this covers everything else.
 *
 * It exists because import-time provisioning alone inherits each leaf app's
 * repair-hook wiring, and that wiring is frequently wrong. Nextcloud runs
 * `migrateSchemaOnly()` on a FIRST install — `<post-migration>` repair steps
 * never run and never will, and `<install>` is the only unconditional hook
 * (see \OC\Installer::installAppLastSteps). Six fleet apps declare no
 * `<install>` block at all, so their `InitializeSettings` register import — and
 * with it any group provisioning riding on it — silently does nothing on a fresh
 * instance, which is precisely when the groups do not yet exist.
 *
 * The sweep reads the LIVE registers and schemas rather than the shipped files,
 * so it also covers virtual OpenBuild apps that ship no `register.json`, and
 * restores a group an administrator deleted by hand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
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

namespace OCA\OpenRegister\Service\Authorization;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reconciles declared RBAC groups into Nextcloud on a schedule.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class GroupReconciler implements GroupReconcilerInterface {

	/**
	 * App-config key prefix under which each app's declared group list is stored
	 * by {@see \OCA\OpenRegister\Service\Configuration\ImportHandler}.
	 *
	 * @var string
	 */
	public const DECLARED_GROUPS_PREFIX = 'declared_groups_';

	/**
	 * Declared-group extraction. It holds no state, so the reconciler builds it.
	 *
	 * @var RbacGroupCollector
	 */
	private readonly RbacGroupCollector $collector;

	/**
	 * Constructor.
	 *
	 * @param GroupDeclarationSources $sources Live registers, live schemas and stored declarations.
	 * @param GroupProvisioner $provisioner Create-only group provisioning.
	 * @param LoggerInterface $logger PSR logger.
	 * @param GroupRightsReconciler|null $rightsReconciler Restores product-owned groups' rights (REQ-RAH-003); null skips that.
	 */
	public function __construct(
		private readonly GroupDeclarationSources $sources,
		private readonly GroupProvisioner $provisioner,
		private readonly LoggerInterface $logger,
		private readonly ?GroupRightsReconciler $rightsReconciler = null,
	) {
		$this->collector = new RbacGroupCollector();
	}//end __construct()

	/**
	 * Run one reconciliation sweep.
	 *
	 * Never throws — this runs from a background job, where an exception would
	 * abort the whole tick and take unrelated work with it.
	 *
	 * @return array{declared: string[], created: string[]} What was declared and what was created.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function reconcile(): array {
		try {
			return $this->sweep();
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[GroupReconciler] sweep failed: ' . $e->getMessage(),
				context: ['exception' => $e]
			);

			return $this->nothingReconciled();
		}
	}//end reconcile()

	/**
	 * Provision every group the declarations name, then restore their declared rights.
	 *
	 * @return array{declared: string[], created: string[], rights?: list<array<string, string>>} What was declared,
	 *     what was created and, when the rights reconciler is wired, which rights were restored or removed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	private function sweep(): array {
		$declared = $this->collectDeclared();
		if (empty($declared) === true) {
			return $this->nothingReconciled();
		}

		$result = $this->provisioner->provision(groups: $declared, declaredBy: 'group-reconciler');
		$swept = [
			'declared' => $declared,
			'created' => $result['created'],
		];
		if ($this->rightsReconciler !== null) {
			$swept['rights'] = $this->rightsReconciler->reconcile();
		}

		return $swept;
	}//end sweep()

	/**
	 * The outcome of a sweep that declared nothing, or failed.
	 *
	 * @return array{declared: string[], created: string[]} Empty lists.
	 */
	private function nothingReconciled(): array {
		return [
			'declared' => [],
			'created' => [],
		];
	}//end nothingReconciled()

	/**
	 * Collect every declared group id on the instance.
	 *
	 * Unions three sources: live register authorization, live schema (and
	 * property) authorization, and each app's stored declaration — the last of
	 * which carries authored scopes for groups no authorization block references
	 * yet.
	 *
	 * Public because the declared set is what the inventory surface reports on:
	 * "which groups does this instance depend on, and does anyone belong to
	 * them" is unanswerable without it.
	 *
	 * @return string[] Provisionable group ids.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function collectDeclared(): array {
		$groups = array_merge(
			$this->fromLiveRegisters(),
			$this->fromLiveSchemas(),
			$this->fromStoredDeclarations()
		);

		return $this->collector->provisionable(groups: $groups);
	}//end collectDeclared()

	/**
	 * Collect groups from every register's authorization block.
	 *
	 * RBAC and multi-tenancy filtering are explicitly DISABLED. This runs from
	 * cron with no logged-in user and no active organisation, and a filtered
	 * `findAll()` would hand back a short list — or an empty one — making the
	 * sweep report a clean pass over registers it never read.
	 *
	 * @return string[] Group ids (unfiltered).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function fromLiveRegisters(): array {
		$groups = [];
		foreach ($this->sources->registerMapper->findAll(_multitenancy: false) as $register) {
			$groups = array_merge(
				$groups,
				$this->collector->fromAuthorizationBlock(authorization: $register->getAuthorization())
			);
		}

		return $groups;
	}//end fromLiveRegisters()

	/**
	 * Collect groups from every schema's authorization block and property rules.
	 *
	 * RBAC and multi-tenancy filtering are disabled for the same reason as
	 * {@see self::fromLiveRegisters()}.
	 *
	 * @return string[] Group ids (unfiltered).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function fromLiveSchemas(): array {
		$groups = [];
		foreach ($this->sources->schemaMapper->findAll(_rbac: false, _multitenancy: false) as $schema) {
			$groups = array_merge(
				$groups,
				$this->collector->fromSchemaDefinition(
					schemaDefinition: [
						'authorization' => $schema->getAuthorization(),
						'properties' => $schema->getProperties(),
					]
				)
			);
		}

		return $groups;
	}//end fromLiveSchemas()

	/**
	 * Collect groups from each app's stored declaration.
	 *
	 * Covers authored scopes and virtual OpenBuild apps, whose declaration is
	 * never readable from disk.
	 *
	 * @return string[] Group ids (unfiltered).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function fromStoredDeclarations(): array {
		$groups = [];
		foreach ($this->sources->appConfig->getKeys('openregister') as $key) {
			if (str_starts_with($key, self::DECLARED_GROUPS_PREFIX) === false) {
				continue;
			}

			$stored = json_decode($this->sources->appConfig->getValueString('openregister', $key, '[]'), true);
			if (is_array($stored) === false) {
				continue;
			}

			$groups = array_merge($groups, $stored);
		}

		return $groups;
	}//end fromStoredDeclarations()
}//end class
