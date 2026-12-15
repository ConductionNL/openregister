<?php

/**
 * What may be granted on this instance, and who declared it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The read side of PermissionCatalogue: the grantable verbs and their declarations.
 *
 * Every method is described on PermissionCatalogue.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface GrantableVerbsInterface {

	/**
	 * Every grantable permission, keyed by verb.
	 *
	 * @return array<string, array{verb: string, app: string, description: string, levels: array<int, string>, canonical: bool, rulesDecide?: bool}>
	 *         The catalogue.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function all(): array;

	/**
	 * The declarations refused while the catalogue was built.
	 *
	 * @return array<string, string> Verb to reason.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function rejectedDeclarations(): array;

	/**
	 * The verbs, as a flat list.
	 *
	 * @return array<int, string> Every grantable verb.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function verbs(): array;

	/**
	 * Whether one verb may be granted here.
	 *
	 * @param string $verb The verb.
	 *
	 * @return bool True when the catalogue names it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function isGrantable(string $verb): bool;

	/**
	 * The declaration behind one verb, or null when nobody declared it.
	 *
	 * @param string $verb The verb.
	 *
	 * @return array{verb: string, app: string, description: string, levels: array<int, string>, canonical: bool, rulesDecide?: bool}|null
	 *         The entry, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function declarationFor(string $verb): ?array;
}//end interface
