<?php
/**
 * RuntimeGroupRightsInterface: the rights an app writes at runtime for the groups it declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Lets an app declare the rules it projects onto its own schemas and registers
 * at runtime (Core), so the group-rights reconciler keeps them.
 *
 * The reconciler restores a product-owned group's rights to what its app declares
 * and removes every other rule of that group. Rules an app writes after import
 * (a handling team's read and update over the case types it handles) are not in
 * the configuration document, so without a runtime declaration they are removed
 * on the next sweep. A rule declared here counts as declared: it is kept, and
 * put back when it is missing. Only rules of groups the app itself declares are
 * honoured, and only on registers and schemas the app ships.
 *
 * Declare before writing the rules, so a sweep between the write and the
 * declaration does not remove them.
 */
interface RuntimeGroupRightsInterface {

	/**
	 * App-config key prefix under which each app's runtime-declared group rights are stored.
	 *
	 * @var string
	 */
	public const PREFIX = 'runtime_group_rights_';

	/**
	 * Replace the runtime-declared rules of one register or schema an app ships.
	 *
	 * The block is an authorization block as it is written onto the schema or
	 * register; the `roles` map, flags and rules without a provisionable group
	 * are ignored. An empty block withdraws the declaration.
	 *
	 * @param string               $appId         The declaring app; it must own the register or schema.
	 * @param string               $kind          `schema` or `register`.
	 * @param string               $slug          The register or schema slug.
	 * @param array<string, mixed> $authorization The rules the app projects, by action.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the app id, kind or slug is unusable.
	 *
	 * @spec openspec/changes/runtime-projected-group-rights/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
	 */
	public function declare(string $appId, string $kind, string $slug, array $authorization): void;

	/**
	 * What an app declared at runtime, in the shape the import stores.
	 *
	 * @param string $appId The app.
	 *
	 * @return array{schemas: array<string, array<string, list<mixed>>>, registers: array<string, array<string, list<mixed>>>}
	 *
	 * @spec openspec/changes/runtime-projected-group-rights/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
	 */
	public function forApp(string $appId): array;
}//end interface
