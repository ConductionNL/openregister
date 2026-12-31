<?php

/**
 * OpenRegister file entity relations services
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

use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCP\IUserSession;

/**
 * The services of the file entity relations API.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class FileEntityRelationsServices {

	/**
	 * The relation store.
	 *
	 * @var EntityMentionDecisionsInterface
	 */
	public readonly EntityMentionDecisionsInterface $relations;

	/**
	 * Masks a decision the caller may not see.
	 *
	 * @var DecisionVisibilityInterface
	 */
	public readonly DecisionVisibilityInterface $decisionVisibility;

	/**
	 * The caller's session.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * Whether the caller may open the file.
	 *
	 * @var CallerFileRightsInterface
	 */
	public readonly CallerFileRightsInterface $fileAccess;

	/**
	 * Bundle the services.
	 *
	 * @param FileEntityRelationsStore  $relations The relation store and the decision mask.
	 * @param FileEntityRelationsCaller $caller    The caller and their file rights.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(FileEntityRelationsStore $relations, FileEntityRelationsCaller $caller) {
		$this->relations          = $relations->relations;
		$this->decisionVisibility = $relations->decisionVisibility;
		$this->userSession        = $caller->userSession;
		$this->fileAccess         = $caller->fileAccess;
	}//end __construct()
}//end class
