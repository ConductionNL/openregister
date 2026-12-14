<?php

/**
 * OpenRegister Audit Settings Controller
 *
 * The one instance-wide audit setting this change introduces: the window
 * within which consecutive edits by one actor merge into one entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Audit\AuditAggregationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads and writes the audit aggregation window.
 *
 * Admin-only, by carrying no `NoAdminRequired`: deciding that three edits are
 * recorded as one is a decision about what the trail says, and only the person
 * accountable for the trail should be making it.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Settings
 *
 * @psalm-suppress UnusedClass
 */
class AuditSettingsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param AuditAggregationServiceInterface $aggregation  The window.
	 * @param AuditorGroupInterface|null                $auditorGroup The auditor group that reads the instance-wide trails (#2001).
	 */
	public function __construct(
		IRequest $request,
		private readonly AuditAggregationServiceInterface $aggregation,
		private readonly ?AuditorGroupInterface $auditorGroup = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Read the aggregation window.
	 *
	 * Answers the window in seconds, the maximum one may be set to, and
	 * whether anything is merging at all. The maximum travels with the value
	 * so an administrator's form can say what the ceiling is instead of
	 * discovering it by being refused.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The window.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function getAggregationSettings(): JSONResponse {
		try {
			$window = $this->aggregation->windowSeconds();

			return new JSONResponse(data: $this->aggregationWindow(stored: $window));
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end getAggregationSettings()

	/**
	 * Set the aggregation window.
	 *
	 * Zero switches merging off, which is where every instance starts. A
	 * window above the ceiling is clamped rather than refused, and the answer
	 * says what was stored, so a form never reports a window that is not the
	 * one in force.
	 *
	 * @return JSONResponse The window that was stored.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateAggregationSettings(): JSONResponse {
		$seconds = $this->request->getParam('windowSeconds');
		if (is_numeric($seconds) === false) {
			return new JSONResponse(
				data: ['error' => "Send the window in seconds under 'windowSeconds'. Zero switches merging off."],
				statusCode: 400
			);
		}

		try {
			$stored = $this->aggregation->setWindowSeconds((int)$seconds);

			return new JSONResponse(data: $this->aggregationWindow(stored: $stored));
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 500);
		}
	}//end updateAggregationSettings()

	/**
	 * The answer describing an aggregation window.
	 *
	 * @param int $stored The window in force, in seconds.
	 *
	 * @return array{windowSeconds: int, maximumSeconds: int, merging: bool} The window, its ceiling and whether it merges
	 */
	private function aggregationWindow(int $stored): array {
		return [
			'windowSeconds' => $stored,
			'maximumSeconds' => AuditAggregationServiceInterface::MAXIMUM_WINDOW_SECONDS,
			'merging' => ($stored > 0),
		];
	}//end aggregationWindow()

	/**
	 * Read the auditor group.
	 *
	 * Members of this one group read the instance-wide audit and search
	 * trails, the processing register and the subject search without being
	 * administrators. An empty group means administrators only.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse `{group}`.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 */
	public function getAuditorGroup(): JSONResponse {
		if ($this->auditorGroup === null) {
			return new JSONResponse(data: ['error' => 'The auditor group is not available'], statusCode: 503);
		}

		return new JSONResponse(data: ['group' => $this->auditorGroup->name()]);
	}//end getAuditorGroup()

	/**
	 * Name the auditor group, or clear it with an empty `group`.
	 *
	 * Admin-only at the framework level (no @NoAdminRequired): who may read
	 * every trail is an administrator's call. A group that does not exist, or
	 * the admin group itself, is refused with 400.
	 *
	 * @return JSONResponse `{group}` as stored.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function updateAuditorGroup(): JSONResponse {
		if ($this->auditorGroup === null) {
			return new JSONResponse(data: ['error' => 'The auditor group is not available'], statusCode: 503);
		}

		$group = $this->request->getParam('group');
		if ($group !== null && is_string($group) === false) {
			return new JSONResponse(data: ['error' => "Send the group id under 'group'; an empty string clears it."], statusCode: 400);
		}

		try {
			return new JSONResponse(data: ['group' => $this->auditorGroup->set(group: (string)$group)]);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		}
	}//end updateAuditorGroup()
}//end class
