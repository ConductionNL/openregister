<?php

/**
 * EntityRelationMapperInterface: the public surface of EntityRelationMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;

/**
 * Every public method of EntityRelationMapper, as the union of its role interfaces. Callers depend on
 * this interface or on the role they use, not on the class.
 *
 * It extends the Files port EntityMentionDecisionsInterface, which other areas ask in Kernel types;
 * the decision roles return the stored EntityRelation row for the same methods. The port is named
 * last: PHP checks a method two parents share against the one inherited first.
 */
interface EntityRelationMapperInterface extends
	EntityRelationLookupInterface,
	EntityRelationRedactionReadsInterface,
	EntityRelationWritesInterface,
	EntityRelationDecisionMetadataInterface,
	EntityRelationDecisionLinkInterface,
	EntityMentionDecisionsInterface
{
}//end interface
