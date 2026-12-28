<?php

/**
 * OpenRegister TimeTrackerLinksController services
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\TimeEntryCaptureService;
use OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface;
use OCP\IRequest;

/**
 * The collaborators of TimeTrackerLinksController, wired by DI autowiring.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class TimeTrackerLinksControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param TimeTrackerLinkServiceInterface $linkService   Backing service.
	 * @param ObjectOperationsInterface       $objectService OR object resolver.
	 * @param TimeEntryCaptureService|null    $capture       Books captured time onto the object's task; null answers 503.
	 * @param IntegrationCreateIdempotency    $idempotency   Runs a capture once per idempotency key; the default one has no store.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function __construct(
		public readonly TimeTrackerLinkServiceInterface $linkService,
		public readonly ObjectOperationsInterface $objectService,
		public readonly ?TimeEntryCaptureService $capture = null,
		public readonly IntegrationCreateIdempotency $idempotency = new IntegrationCreateIdempotency(),
	) {
	}//end __construct()

	/**
	 * The endpoint that books a captured stretch of work for this request, with the bundled capture and idempotency.
	 *
	 * @param IRequest $request The request: its body and its Idempotency-Key header.
	 *
	 * @return TimeCaptureEndpoint The endpoint.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function timeCapture(IRequest $request): TimeCaptureEndpoint {
		return new TimeCaptureEndpoint(request: $request, capture: $this->capture, idempotency: $this->idempotency);
	}//end timeCapture()
}//end class
