<?php

/**
 * OpenRegister TimeTrackerLinkActions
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

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Service\TimeTracker\TimeEntry;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The actions of TimeTrackerLinksController on a resolved object, built from the request.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class TimeTrackerLinkActions {
	/**
	 * Answers a time capture on a resolved object.
	 *
	 * @var TimeCaptureEndpoint
	 */
	private readonly TimeCaptureEndpoint $timeCapture;

	/**
	 * Reads the request for the linked-source actions.
	 *
	 * @var LinkedSourceActionsInterface
	 */
	private readonly LinkedSourceActionsInterface $sourceActions;

	/**
	 * Constructor.
	 *
	 * @param IRequest                           $request  HTTP request.
	 * @param TimeTrackerLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly TimeTrackerLinksControllerServices $services,
	) {
		$this->sourceActions = new LinkedSourceActions(request: $request);
		$this->timeCapture = new TimeCaptureEndpoint(request: $request, capture: $services->capture, idempotency: $services->idempotency);
	}//end __construct()

	/**
	 * The action that links an existing entry named in the body.
	 *
	 * @param Closure $targetOf Resolves the link target of an object.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function link(Closure $targetOf): Closure {
		return $this->sourceActions->linkByTexts(
			params: ['entryType', 'id'],
			link: fn (ObjectEntity $object, string $entryType, string $entryId): TimeTrackerLink => $this->services->linkService->linkEntry(
				$targetOf($object),
				new TimeEntry(type: $entryType, id: $entryId)
			)
		);
	}//end link()

	/**
	 * The action that removes one entry link.
	 *
	 * @param string $entryId The entry to unlink.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function unlink(string $entryId): Closure {
		return $this->sourceActions->unlink(
			unlink: fn (string $uuid) => $this->services->linkService->unlink($uuid, $entryId)
		);
	}//end unlink()

	/**
	 * The action that answers a time capture.
	 *
	 * @param Closure $targetOf Resolves the link target of an object.
	 * @param string  $table    The register and schema, as `register/schema`.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function capture(Closure $targetOf, string $table): Closure {
		return fn (ObjectEntity $object): JSONResponse => $this->timeCapture->answer(
			object: $object,
			target: $targetOf($object),
			table: $table
		);
	}//end capture()

	/**
	 * The clients a link may name, filtered by the request's search.
	 *
	 * @return array<int|string, mixed> The clients.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function availableClients(): array {
		return $this->services->linkService->getAvailableClients($this->sourceActions->search());
	}//end availableClients()
}//end class
