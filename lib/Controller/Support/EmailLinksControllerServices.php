<?php

/**
 * OpenRegister EmailLinksController services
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
use OCA\OpenRegister\Service\EmailLinkServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCheckInterface;
use OCA\OpenRegister\Service\EmailMessageRef;
use OCP\IRequest;

/**
 * The collaborators of EmailLinksController, wired by DI autowiring.
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
 */
final class EmailLinksControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param EmailLinkServiceInterface $emailLinkService Backing service.
	 * @param ObjectOperationsInterface $objectService OR object resolver.
	 * @param ObjectPermissionCheckInterface $permissions Answers the object update right
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
	 */
	public function __construct(
		public readonly EmailLinkServiceInterface $emailLinkService,
		public readonly ObjectOperationsInterface $objectService,
		public readonly ObjectPermissionCheckInterface $permissions,
	) {
	}//end __construct()

	/**
	 * The mail message the request names, with its uid.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return EmailMessageRef|null The message, or null when the account or message id is missing.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function messageFrom(IRequest $request): ?EmailMessageRef {
		$mailAccountId = (int)$request->getParam('mailAccountId', 0);
		$messageId     = (string)$request->getParam('messageId', '');
		if ($mailAccountId === 0 || $messageId === '') {
			return null;
		}

		return (new EmailMessageRef(mailAccountId: $mailAccountId, messageId: $messageId))
			->withUid(uid: (string)$request->getParam('messageUid', ''));
	}//end messageFrom()
}//end class
