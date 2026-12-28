<?php

/**
 * OpenRegister file entity relations store
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;

/**
 * The relation store of a file and the mask of the decisions on it.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileEntityRelationsStore {
	/**
	 * Bundle the services.
	 *
	 * @param EntityMentionDecisionsInterface $relations          The relation store.
	 * @param DecisionVisibilityInterface     $decisionVisibility Masks a decision the caller may not see.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly EntityMentionDecisionsInterface $relations,
		public readonly DecisionVisibilityInterface $decisionVisibility,
	) {
	}//end __construct()
}//end class
