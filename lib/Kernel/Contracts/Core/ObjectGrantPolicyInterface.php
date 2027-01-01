<?php

/**
 * ObjectGrantPolicyInterface: one role of ObjectGrantsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;

/**
 * Who may manage grant definitions, which verbs exist, token grants and organisation rights.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface}, which extends it.
 */
interface ObjectGrantPolicyInterface {

	/**
	 * Whether the caller may manage a definition with this authorization block.
	 *
	 * @param ?array $authorization The definition's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function mayManageDefinition(?array $authorization): bool;

	/**
	 * The verbs a permission can carry.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function verbs(): array;

	/**
	 * Why a token grant may not be issued, or null when it may.
	 *
	 * @param TokenGrantIssue $issue The submitted grant, the issuer's verbs and the moment.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function tokenGrantRefusal(TokenGrantIssue $issue): ?string;

	/**
	 * Whether a user may use an organisation special right (such as `llm_use`) in an organisation.
	 *
	 * @param string      $right            The special right.
	 * @param string      $userId           The user.
	 * @param string|null $organisationUuid The organisation, or null when there is none.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	public function mayUse(string $right, string $userId, ?string $organisationUuid): bool;
}//end interface
