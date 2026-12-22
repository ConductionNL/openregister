<?php

/**
 * Class DeletedStatisticsController
 *
 * The trash's statistics: how much is deleted per window, and, for an
 * administrator, who deleted it. Split from DeletedController, which keeps
 * listing, restoring and destroying.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedStatistics;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Class DeletedStatisticsController
 *
 * Serves GET /api/deleted/statistics and GET /api/deleted/top-deleters.
 *
 * @psalm-suppress UnusedClass
 */
class DeletedStatisticsController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * The deleted controllers' injected services.
	 *
	 * @var DeletedControllerServices
	 */
	private readonly DeletedControllerServices $services;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * Constructor for the DeletedStatisticsController
	 *
	 * @param IRequest                  $request  The request object
	 * @param DeletedControllerServices $services The deleted controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		DeletedControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->logger   = $services->access->logger;
	}//end __construct()

	/**
	 * Get statistics for deleted objects
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with deletion statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-a-window-only-when-the-wider-one-holds-rows
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function statistics(): JSONResponse {
		try {
			$statistics = new DeletedStatistics(services: $this->services);

			return new JSONResponse(data: $statistics->statisticsData(counts: $statistics->deletedCounts()));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get statistics');
		}
	}//end statistics()

	/**
	 * Get top deleters statistics
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with top deleters data
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function topDeleters(): JSONResponse {
		// SEC-CTRL: admin-only — cross-user deletion analytics (usernames are
		// PII); a tenant-wide management surface, not per-user data.
		if ($this->services->access->authorizer->isCurrentUserAdmin() === false) {
			return new JSONResponse(data: ['error' => 'Admin privileges required'], statusCode: 403);
		}

		try {
			// The admin reads the whole trash: one walk over every table's
			// deleted markers, counted per deleting user.
			$counts = $this->services->store->objectEntityMapper->countDeletedSinceAcrossAllMagicTables(
				since: [],
				_rbac: false,
				_multitenancy: false
			);

			return new JSONResponse(data: (new DeletedStatistics(services: $this->services))->rankDeleters(byDeleter: $counts['byDeleter']));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get top deleters');
		}
	}//end topDeleters()
}//end class
