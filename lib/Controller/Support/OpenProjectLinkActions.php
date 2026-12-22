<?php

/**
 * OpenRegister OpenProjectLinkActions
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
use OCA\OpenRegister\Db\OpenProjectLink;
use OCA\OpenRegister\Service\OpenProjectLinkServiceInterface;
use OCA\OpenRegister\Service\WorkPackageDraft;
use OCP\IRequest;

/**
 * The actions of OpenProjectLinksController on a resolved object, built from the request.
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
final class OpenProjectLinkActions {
	/**
	 * Reads the request for the linked-source actions.
	 *
	 * @var LinkedSourceActions
	 */
	private readonly LinkedSourceActions $sourceActions;

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request     HTTP request.
	 * @param OpenProjectLinkServiceInterface $linkService Backing service.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly OpenProjectLinkServiceInterface $linkService,
	) {
		$this->sourceActions = new LinkedSourceActions(request: $request);
	}//end __construct()

	/**
	 * The action that links an existing work package named in the body.
	 *
	 * @param Closure $targetOf Resolves the link target of an object.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function link(Closure $targetOf): Closure {
		return $this->sourceActions->linkById(
			param: 'workPackageId',
			link: fn (ObjectEntity $object, int $workPackageId) => $this->linkService->linkWorkPackage($targetOf($object), $workPackageId)
		);
	}//end link()

	/**
	 * The action that creates a work package from the body and links it.
	 *
	 * @param Closure $targetOf Resolves the link target of an object.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function createAndLink(Closure $targetOf): Closure {
		return $this->sourceActions->linkByTexts(
			params: ['projectId', 'subject'],
			link: fn (ObjectEntity $object, string $projectId, string $subject): OpenProjectLink => $this->linkService->createAndLinkDraft(
				$targetOf($object),
				new WorkPackageDraft(projectId: $projectId, subject: $subject, type: (string)$this->request->getParam('type', ''))
			)
		);
	}//end createAndLink()

	/**
	 * The action that removes one work package link.
	 *
	 * @param string $wpId The work package to unlink.
	 *
	 * @return Closure The action on a resolved object.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function unlink(string $wpId): Closure {
		return $this->sourceActions->unlink(
			unlink: fn (string $uuid) => $this->linkService->unlink($uuid, (int)$wpId)
		);
	}//end unlink()

	/**
	 * The work packages a link may name, filtered by the request's search.
	 *
	 * @return array<int|string, mixed> The work packages.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function availableWorkPackages(): array {
		return $this->linkService->getAvailableWorkPackages($this->sourceActions->search());
	}//end availableWorkPackages()
}//end class
