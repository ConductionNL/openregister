<?php

/**
 * MagicAccessPredicateInterface: The access predicates the mapper applies: RBAC row predicates, organisation boundary and readable-identifier checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The access predicates the mapper applies: RBAC row predicates, organisation boundary and readable-identifier checks.
 *
 * One role of MagicMapperInterface: a caller that needs only this role types against it.
 *
 * It is the union of MagicRbacPredicateInterface (the RBAC row predicate, action qualification and readable
 * uuids) and MagicOrganisationBoundaryInterface (the organisation boundary decisions for a schema or row).
 */
interface MagicAccessPredicateInterface extends MagicRbacPredicateInterface, MagicOrganisationBoundaryInterface {
}//end interface
