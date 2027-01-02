<?php

/**
 * OpenRegister Handoff Aggregate Controller
 *
 * REST surface for running an aggregate handoff: one call delivers every group
 * of the source schema's selected objects to the provider of the Batch kind.
 * `#[NoAdminRequired]`: the service reads the members and creates the targets
 * as the calling user, so the caller's read and create permissions decide.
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
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\HandoffRefusals;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRequest;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Runs a declared aggregate handoff.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
class HandoffAggregateController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request The request.
	 * @param HandoffAggregateService $service The aggregate handoff runner.
	 * @param LoggerInterface         $logger  The logger for unexpected failures.
	 */
	public function __construct(
		IRequest $request,
		private readonly HandoffAggregateService $service,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * POST /api/handoffs/{register}/{schema}/{handoffId}/aggregate
	 *
	 * 200 with one result per group (`idempotencyKey`, `memberIds`, `status`),
	 * 403 when the caller may not create on the provider, 404 when the schema
	 * declares no such aggregate handoff, 409 when no provider takes the kind.
	 *
	 * The register and schema come from the route's `{register}` and `{schema}` parts.
	 *
	 * @param string $handoffId The declared handoff entry id.
	 *
	 * @return JSONResponse The results or a typed error.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	#[NoAdminRequired]
	public function execute(string $handoffId): JSONResponse {
		try {
			$groups = $this->service->execute(request: $this->aggregateRequest(handoffId: $handoffId));
			return new JSONResponse(data: ['groups' => $groups], statusCode: Http::STATUS_OK);
		} catch (HandoffException $e) {
			return (new HandoffRefusals())->response(e: $e);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(data: ['error' => 'forbidden', 'message' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (\Throwable $e) {
			return $this->internalError(e: $e);
		}

	}//end execute()

	/**
	 * The run the route names: its register and schema parts and the handoff id.
	 *
	 * @param string $handoffId The declared handoff entry id.
	 *
	 * @return HandoffAggregateRequest The request.
	 */
	private function aggregateRequest(string $handoffId): HandoffAggregateRequest {
		return new HandoffAggregateRequest(
			register: (string) $this->request->getParam(key: 'register'),
			schema: (string) $this->request->getParam(key: 'schema'),
			handoffId: $handoffId
		);

	}//end aggregateRequest()

	/**
	 * Log an unexpected failure and answer a generic 500.
	 *
	 * @param \Throwable $e The failure.
	 *
	 * @return JSONResponse The 500.
	 */
	private function internalError(\Throwable $e): JSONResponse {
		$this->logger->error(message: '[HandoffAggregateController] execute failed: '.$e->getMessage(), context: ['exception' => $e]);

		return new JSONResponse(data: ['error' => 'internal', 'message' => 'Aggregate handoff failed.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);

	}//end internalError()

}//end class
