<?php

/**
 * The contract callers of DenyResolver type against.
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
 * Read the deny block of an authorization, its entries for one action, and merge two blocks.
 */
interface DenyBlockReaderInterface {

	/**
	 * The deny sub-block of one authorization block.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return array<string, array> The deny block, keyed by action; empty when none is declared.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function denyBlock(?array $authorization): array;

	/**
	 * Whether a block declares any denial at all.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 *
	 * @return bool True when at least one action carries a non-empty deny list.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function declaresAnyDeny(?array $authorization): bool;

	/**
	 * The deny entries written for one action.
	 *
	 * @param array|null $authorization An authorization block, or null.
	 * @param string     $action        The verb being decided.
	 *
	 * @return array<int, mixed> The entries, in declaration order.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function entriesFor(?array $authorization, string $action): array;

	/**
	 * Union two deny blocks, so a narrower level can only ADD denials.
	 *
	 * @param array|null $baseline The deny block resolved from the schema or register.
	 * @param array|null $override The deny block declared closer to the object.
	 *
	 * @return array<string, array> The union, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function mergeDeny(?array $baseline, ?array $override): array;
}//end interface
