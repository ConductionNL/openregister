<?php

/**
 * MagicRbacQueryInterface: the RBAC questions the magic search asks.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The part of {@see MagicRbacHandler} that MagicSearchHandler uses: row filters,
 * their raw-SQL form, and the organisation-boundary questions. It is the union of
 * the two focused interfaces it extends.
 */
interface MagicRbacQueryInterface extends MagicRbacFilterInterface, MagicRbacOrganisationInterface
{
}//end interface
