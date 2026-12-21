<?php

/**
 * The signed-in user as a plain viewer, for the flows shared with them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow\FlowViewer;
use Throwable;

/**
 * An administrator's own viewer, for "shared with me", where seeing everything
 * is not the question.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
class FlowSharedViewer {

	/**
	 * Constructor.
	 *
	 * @param FlowServicePlatform $platform The user session and the lazy service lookup.
	 * @param string|null         $uid      The acting user, or null without a session.
	 */
	public function __construct(
		private readonly FlowServicePlatform $platform,
		private readonly ?string $uid,
	) {
	}//end __construct()

	/**
	 * The acting user's viewer, owning nothing unowned.
	 *
	 * @return FlowViewer|null Null without a session.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function viewer(): ?FlowViewer {
		if ($this->uid === null || $this->uid === '') {
			return null;
		}

		return new FlowViewer(uid: $this->uid, groupIds: $this->sessionGroupIds(), seesUnowned: false);
	}//end viewer()

	/**
	 * The groups of the signed-in user, none without a session or when they cannot be read.
	 *
	 * @return array<int, string> The group ids.
	 */
	private function sessionGroupIds(): array {
		$user = $this->platform->userSession->getUser();
		if ($user === null) {
			return [];
		}

		try {
			return $this->platform->container->get(FlowAccess::class)->groupIdsOf(user: $user);
		} catch (Throwable $e) {
			return [];
		}
	}//end sessionGroupIds()
}//end class
