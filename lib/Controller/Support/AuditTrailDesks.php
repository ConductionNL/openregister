<?php

/**
 * OpenRegister audit trail desks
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

use OCP\IRequest;

/**
 * The collaborators behind the audit-trail routes, built from the controller's services and request.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditTrailDesks {

	/**
	 * Who is signed in, and which groups they are in.
	 *
	 * @var AuditTrailPlatform
	 */
	public readonly AuditTrailPlatform $platform;

	/**
	 * Reads the list parameters from the request.
	 *
	 * @var AuditListParams
	 */
	public readonly AuditListParams $listParams;

	/**
	 * Serves the audit log of one object.
	 *
	 * @var AuditObjectLogs
	 */
	public readonly AuditObjectLogs $objectLogs;

	/**
	 * Finds the object an audit history is read for.
	 *
	 * @var AuditHistoryObject
	 */
	public readonly AuditHistoryObject $history;

	/**
	 * Exports the audit log.
	 *
	 * @var AuditExports
	 */
	public readonly AuditExports $exports;

	/**
	 * Reads the own-rows list and a subject's trail.
	 *
	 * @var AuditTrailReads
	 */
	public readonly AuditTrailReads $reads;

	/**
	 * Serves the audit trail of one object.
	 *
	 * @var AuditObjectTrails
	 */
	public readonly AuditObjectTrails $objectTrails;

	/**
	 * Serves the offset-paged audit list.
	 *
	 * @var AuditOffsetPages
	 */
	public readonly AuditOffsetPages $offsetPages;

	/**
	 * Build every collaborator.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 * @param IRequest                     $request  The request to read.
	 */
	public function __construct(AuditTrailControllerServices $services, IRequest $request) {
		$this->platform = $services->platform;
		$this->listParams = new AuditListParams(request: $request);
		$this->objectLogs = new AuditObjectLogs(services: $services, request: $request);
		$this->history = new AuditHistoryObject(services: $services);
		$this->exports = new AuditExports(services: $services, request: $request);
		$this->reads = new AuditTrailReads(services: $services, request: $request, listParams: $this->listParams);
		$this->objectTrails = new AuditObjectTrails(services: $services, history: $this->history, listParams: $this->listParams);
		$this->offsetPages = new AuditOffsetPages(services: $services, listParams: $this->listParams);
	}//end __construct()
}//end class
