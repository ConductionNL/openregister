<?php

/**
 * EntityMentionDecisionsInterface: the entity mentions found in files, and the decisions linked to them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Files
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Files;

/**
 * Reads the entity mentions of a file or an entity, and records the decision taken on one.
 *
 * Files answers: the entity relation store implements it through EntityRelationMapperInterface,
 * which extends this port. Higher areas (the entity-relation and decision endpoints) ask.
 * The port speaks Kernel types only: a relation is the Kernel EntityRelationInterface,
 * which the stored row implements.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/files.md
 */
interface EntityMentionDecisionsInterface extends
	EntityMentionLookupInterface,
	EntityMentionDecisionLinkInterface,
	EntityMentionDecisionFieldsInterface {
}//end interface
