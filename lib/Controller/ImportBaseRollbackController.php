<?php

/**
 * OpenRegister Import Base Rollback Controller
 *
 * Rolls a completed whole-base import back. Administrators only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ImportPreviewDomain;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * ImportBaseRollbackController.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ImportBaseRollbackController extends Controller {
	/**
	 * Rolls a whole-base import back, null where the service is not wired.
	 *
	 * @var BaseImportRollback|null
	 */
	private readonly ?BaseImportRollback $rollback;

	/**
	 * Current-user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request      HTTP request.
	 * @param ImportPreviewDomain $domain       The import services; its rollback part is null where absent.
	 * @param IUserSession        $userSession  Current-user session.
	 * @param IGroupManager       $groupManager Tells an administrator from anyone else.
	 */
	public function __construct(
		IRequest $request,
		ImportPreviewDomain $domain,
		IUserSession $userSession,
		IGroupManager $groupManager,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->rollback     = $domain->baseRollback;
		$this->userSession  = $userSession;
		$this->groupManager = $groupManager;
	}//end __construct()

	/**
	 * Roll a completed whole-base import back within seven days: the objects it
	 * created are deleted; updated objects, the register and its types stay (REQ-WBB-001).
	 *
	 * @param int $id The bulk job of the import.
	 *
	 * @return JSONResponse 200 with the job and `report.rolledBack`, or 400 / 401 / 403 / 503.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	#[NoAdminRequired]
	public function rollbackBase(int $id): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(data: ['error' => 'Authentication required'], statusCode: 401);
		}

		if ($this->groupManager->isAdmin($uid) === false) {
			return new JSONResponse(data: ['error' => 'Only administrators may import a whole base, so only they may roll one back'], statusCode: 403);
		}

		if ($this->rollback === null) {
			return new JSONResponse(data: ['error' => 'Rolling back a whole base is not available'], statusCode: 503);
		}

		try {
			return new JSONResponse(data: $this->rollback->rollBack(jobId: $id, uid: $uid));
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: 400);
		}
	}//end rollbackBase()
}//end class
