<?php

/**
 * The contract callers of PermissionCatalogue type against.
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
 * The narrow contract of PermissionCatalogue, bound in ContractBindings, as the union of its roles.
 *
 * The constants live on PermissionVocabularyInterface and its halves, the methods on
 * GrantableVerbsInterface and GrantVerbCheckInterface; callers depend on this interface or on the role
 * they use. Every method is described on PermissionCatalogue.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
interface PermissionCatalogueInterface extends
	PermissionVocabularyInterface,
	GrantableVerbsInterface,
	GrantVerbCheckInterface {
}//end interface
