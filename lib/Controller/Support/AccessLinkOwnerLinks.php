<?php

/**
 * What an owner asks of the links on a subject, read from the request.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * Lists, switches and revokes the links an owner manages.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkOwnerLinks {

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request Current request.
	 * @param AccessLinkDomain $domain  The link lifecycle and the subject links.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly AccessLinkDomain $domain,
	) {
	}//end __construct()

	/**
	 * The links the user may see: those on the requested subject, else all their own.
	 *
	 * @param string $userId The caller.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when the subject is not theirs.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function listedFor(string $userId): ?array {
		$subjectType = TrimmedRequestParam::read(request: $this->request, name: 'subjectType');
		$subjectId = TrimmedRequestParam::read(request: $this->request, name: 'subjectId');
		if ($subjectType === null || $subjectId === null) {
			return $this->domain->links->listForUser(userId: $userId);
		}

		return $this->domain->subjectLinks->listOn(subjectType: $subjectType, subjectId: $subjectId, userId: $userId);
	}//end listedFor()

	/**
	 * Switch a link off or on, as the request says.
	 *
	 * @param int    $id     The link id.
	 * @param string $userId The caller.
	 *
	 * @return array<string, mixed>|null The updated link, or null when it is not theirs.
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
	 * Revoke a link through the subject it sits on, for a caller who may publish that subject.
	 *
	 * @param int $id The link id.
	 *
	 * @return boolean Whether a link was revoked.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function revokedOnSubject(int $id): bool {
		return $this->domain->subjectLinks->revokeOn(
			id: $id,
			subjectType: (string)TrimmedRequestParam::read(request: $this->request, name: 'subjectType'),
			subjectId: (string)TrimmedRequestParam::read(request: $this->request, name: 'subjectId')
		);
	}//end revokedOnSubject()
}//end class
