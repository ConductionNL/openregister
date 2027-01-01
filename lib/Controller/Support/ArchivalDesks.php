<?php

/**
 * OpenRegister archival desks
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

/**
 * The collaborators behind the archival routes, built from the controller's services.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalDesks {

	/**
	 * Who is calling, and the audit line.
	 *
	 * @var ArchivalAccess
	 */
	public readonly ArchivalAccess $access;

	/**
	 * Reads destruction lists.
	 *
	 * @var ArchivalListViews
	 */
	public readonly ArchivalListViews $views;

	/**
	 * Creates destruction lists.
	 *
	 * @var ArchivalListCreation
	 */
	public readonly ArchivalListCreation $creation;

	/**
	 * Records a reviewer's answer.
	 *
	 * @var ArchivalReviewDesk
	 */
	public readonly ArchivalReviewDesk $reviewDesk;

	/**
	 * Assigns or unassigns the reviewer of one entry.
	 *
	 * @var ArchivalReviewAssignments
	 */
	public readonly ArchivalReviewAssignments $assignments;

	/**
	 * The entries waiting on a reviewer.
	 *
	 * @var ArchivalReviewQueue
	 */
	public readonly ArchivalReviewQueue $queue;

	/**
	 * Recomputes and reclassifies nominations.
	 *
	 * @var ArchivalNominationDesk
	 */
	public readonly ArchivalNominationDesk $nominationDesk;

	/**
	 * Build every collaborator over one shared access object.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(ArchivalControllerServices $services) {
		$this->access = new ArchivalAccess(session: $services->session, mappers: $services->mappers);
		$this->views = new ArchivalListViews(access: $this->access, services: $services);
		$this->creation = new ArchivalListCreation(services: $services);
		$this->reviewDesk = new ArchivalReviewDesk(access: $this->access, services: $services);
		$this->assignments = new ArchivalReviewAssignments(access: $this->access, services: $services);
		$this->queue = new ArchivalReviewQueue(access: $this->access, services: $services);
		$this->nominationDesk = new ArchivalNominationDesk(
			access: $this->access,
			nominations: $services->nomination->nominations,
			mappers: $services->mappers
		);
	}//end __construct()
}//end class
