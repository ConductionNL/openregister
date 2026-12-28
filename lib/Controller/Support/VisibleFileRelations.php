<?php

/**
 * OpenRegister VisibleFileRelations
 *
 * A file's entity relations as the signed-in user may see them.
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
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibilityInterface;
use OCP\IUserSession;

/**
 * Reads a file's relations and masks each decision the signed-in user may not see.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class VisibleFileRelations {

	/**
	 * Constructor.
	 *
	 * @param EntityMentionDecisionsInterface $relations          The relation store.
	 * @param DecisionVisibilityInterface     $decisionVisibility Masks a decision the caller may not see.
	 * @param IUserSession                    $userSession        The caller's session.
	 */
	public function __construct(
		private readonly EntityMentionDecisionsInterface $relations,
		private readonly DecisionVisibilityInterface $decisionVisibility,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The file's relations as the signed-in user may see them.
	 *
	 * Reads the store: call it only for a file the caller may open.
	 *
	 * @param int $fileId A file the caller may open.
	 *
	 * @return list<array<string, mixed>> The presented relations.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function of(int $fileId): array {
		$userId = (string)$this->userSession->getUser()?->getUID();

		return $this->decisionVisibility->presentAll(relations: $this->relations->findByFileId($fileId), userId: $userId);
	}//end of()
}//end class
