<?php

/**
 * RecomputeController: re-derive the calculated fields of a selection of objects.
 *
 * `POST /api/objects/{register}/{schema}/recompute` re-evaluates every
 * materialised calculation over the objects named by `ids`, or matched by the
 * object list `filters`, and answers how many it changed. Above 500 objects
 * the work is queued as a recorded run on the operations console.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeSelection;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Recomputes the calculated fields of the selected objects, as the signed-in user.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class RecomputeController extends Controller {

	/**
	 * Wire the rematerialiser, the recompute queue and the session.
	 *
	 * @param IRequest                  $request        The request.
	 * @param CalculationRematerialiser $rematerialiser Re-evaluates and saves the rows.
	 * @param CalculationRecomputeQueueInterface $recomputeQueue Queues a recorded run above the synchronous limit.
	 * @param IUserSession              $userSession    The signed-in user, whose update right each object needs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		IRequest $request,
		private readonly CalculationRematerialiser $rematerialiser,
		private readonly CalculationRecomputeQueueInterface $recomputeQueue,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Recompute the calculated fields of the objects named by `ids` or matched by `filters`.
	 *
	 * Each object needs the caller's update right; one they may not update is
	 * failed as `forbidden` and never written. `dryRun` counts without writing.
	 *
	 * @param string $register The register slug, uuid or id.
	 * @param string $schema   The schema slug, uuid or id.
	 *
	 * @return JSONResponse `{touched, unchanged, failed}`, or `{run}` with status 202 when queued.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 *
	 * @no-admin-idor-exempt Guarded downstream: a filter selection is read through MagicSearchHandler with RBAC + multitenancy on (the caller's
	 *   scope), and CalculationRematerialiser::mayUpdate writes a row only when the caller holds its update right
	 *   (ObjectUpdateRights::mayUpdateObject), counting it failed/forbidden otherwise. An id the caller names but cannot read
	 *   also answers forbidden, which only confirms an id the caller already holds; values are never returned.
	 */
	public function recompute(string $register, string $schema): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in'], Http::STATUS_UNAUTHORIZED);
		}

		$selection = $this->selection(actor: $user->getUID());
		if ($selection === null) {
			return new JSONResponse(['error' => 'Send either ids or filters, not both'], Http::STATUS_BAD_REQUEST);
		}

		$table = $this->tableOf(register: $register, schema: $schema);
		if ($table === null) {
			return new JSONResponse(['error' => 'Register or schema not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->recomputeIn(table: $table, selection: $selection);
	}//end recompute()

	/**
	 * The register and schema to recompute in, or null when either does not resolve.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 *
	 * @return RegisterSchema|null The pair.
	 */
	private function tableOf(string $register, string $schema): ?RegisterSchema {
		try {
			return $this->rematerialiser->table(register: $register, schema: $schema);
		} catch (Throwable $e) {
			return null;
		}
	}//end tableOf()

	/**
	 * Recompute the selection now, or queue it when it is above the synchronous limit.
	 *
	 * @param RegisterSchema     $table     The register and schema.
	 * @param RecomputeSelection $selection The objects to recompute.
	 *
	 * @return JSONResponse The result, or the queued job.
	 */
	private function recomputeIn(RegisterSchema $table, RecomputeSelection $selection): JSONResponse {
		$dryRun = filter_var($this->request->getParam('dryRun', false), FILTER_VALIDATE_BOOLEAN);
		if ($this->rematerialiser->countUpTo(table: $table, selection: $selection) > CalculationRematerialiser::SYNC_LIMIT) {
			return $this->queue(table: $table, selection: $selection, dryRun: $dryRun);
		}

		$result = $this->rematerialiser->run(table: $table, selection: $selection, dryRun: $dryRun);
		return new JSONResponse($result->toArray());
	}//end recomputeIn()

	/**
	 * The request's selection: `ids`, or `filters` (none: the whole schema); null when both are sent.
	 *
	 * @param string $actor The signed-in user.
	 *
	 * @return RecomputeSelection|null The selection, or null when it is ambiguous.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecomputeSelection and RecomputeResult are immutable values; their named constructors hold no state
	 *                                                          to inject.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function selection(string $actor): ?RecomputeSelection {
		$ids     = $this->request->getParam('ids');
		$filters = $this->request->getParam('filters');
		if (is_array($filters) === false) {
			$filters = [];
		}

		if (is_array($ids) === true) {
			if ($filters !== []) {
				return null;
			}

			return RecomputeSelection::ofIds(ids: $ids, actor: $actor);
		}

		return RecomputeSelection::ofFilters(filters: $filters, actor: $actor);
	}//end selection()

	/**
	 * Queue the recompute as a recorded run; the operations console lists it with its counts.
	 *
	 * @param RegisterSchema     $table     The register and schema.
	 * @param RecomputeSelection $selection The rows and the user asking.
	 * @param bool               $dryRun    Count only.
	 *
	 * @return JSONResponse `{run}` with status 202.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The request's own dry-run flag, carried into the job.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function queue(RegisterSchema $table, RecomputeSelection $selection, bool $dryRun): JSONResponse {
		$argument = array_merge(
			$selection->toArgument(),
			[
				'register' => $table->register->getId(),
				'schema'   => $table->schema->getId(),
				'dryRun'   => $dryRun,
			]
		);
		$this->recomputeQueue->queue(argument: $argument);
		return new JSONResponse(
			['run' => ['queued' => true, 'register' => $argument['register'], 'schema' => $argument['schema']]],
			Http::STATUS_ACCEPTED
		);
	}//end queue()
}//end class
