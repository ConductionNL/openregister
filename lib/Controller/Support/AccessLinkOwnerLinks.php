<?php

/**
 * The owner's side of access links: listing, switching and revoking.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * The links a caller minted or may publish, a link switched off or on, and
 * a revoke through the subject the caller may publish.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
 */
final class AccessLinkOwnerLinks {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request       The current request.
	 * @param AccessLinkHolderRequest $holderRequest The request reads.
	 * @param AccessLinkDomain        $domain        The access-link domain services.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly AccessLinkHolderRequest $holderRequest,
		private readonly AccessLinkDomain $domain,
	) {
	}//end __construct()

	/**
	 * The links the caller minted, or, with `subjectType` and `subjectId`, every link on that
	 * subject when the caller may publish it.
	 *
	 * @param string $userId The calling principal.
	 *
	 * @return array<int, mixed>|null The links, or null when the caller may not see the subject's links.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
	 */
	public function listedFor(string $userId): ?array {
		$subjectType = $this->holderRequest->stringParam(name: 'subjectType');
		$subjectId = $this->holderRequest->stringParam(name: 'subjectId');
		if ($subjectType === null || $subjectId === null) {
			return $this->domain->links->listForUser(userId: $userId);
		}

		return $this->domain->publishing->subjectLinks->listOn(subjectType: $subjectType, subjectId: $subjectId, userId: $userId);
	}//end listedFor()

	/**
	 * Switch one of the caller's own links off or back on, as the request's `disabled` asks.
	 *
	 * @param int    $id     The link row id.
	 * @param string $userId The calling principal.
	 *
	 * @return array<string, mixed>|null The switched link, or null when it is not the caller's.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function switched(int $id, string $userId): ?array {
		if ((bool)$this->request->getParam('disabled', false) === true) {
			return $this->domain->links->disable(id: $id, userId: $userId);
		}

		return $this->domain->links->enable(id: $id, userId: $userId);
	}//end switched()

	/**
	 * Revoke a link through the subject the request names, when the caller may publish it.
	 *
	 * @param int $id The link row id.
	 *
	 * @return bool True when the link was revoked.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
	 */
	public function revokedOnSubject(int $id): bool {
		return $this->domain->publishing->subjectLinks->revokeOn(
			id: $id,
			subjectType: (string)$this->holderRequest->stringParam(name: 'subjectType'),
			subjectId: (string)$this->holderRequest->stringParam(name: 'subjectId')
		);
	}//end revokedOnSubject()
}//end class
