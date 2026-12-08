<?php

/**
 * OpenRegister SaveActor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Contract;

use OCP\IUser;

/**
 * On whose behalf one object save is written, and who owns a row it creates.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class SaveActor {

	/**
	 * Constructor.
	 *
	 * @param IUser|null  $currentUser Explicit acting user for `@self.folder` access checks; null resolves
	 *                                 `IUserSession::getUser()`. Non-HTTP callers (cron, import pipelines,
	 *                                 event listeners) MUST pass one to avoid the default-deny fall-through
	 *                                 on every folder-bound save.
	 * @param string|null $owner       An explicit owner for a NEW object (a draft's scope value such as
	 *                                 `portal:<subjectRef>`, decision 195). Service-level only: no controller
	 *                                 forwards it. An update keeps the stored owner.
	 * @param bool        $unowned     Stamp the SYSTEM identity as owner even when a user session exists, for
	 *                                 a genuinely anonymous write (a citizen submitting a public form). No
	 *                                 controller forwards it, so no REST request can ask to be anonymised.
	 * @param string|null $organisation The organisation of a NEW object, set by trusted server code only (a
	 *                                 federation share pins its own organisation). Never read from request
	 *                                 data. Wins over `@self.organisation`, a schema's organisation property
	 *                                 and the active organisation. An update keeps the stored organisation.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Attributed writes are the default.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly ?IUser $currentUser=null,
		public readonly ?string $owner=null,
		public readonly bool $unowned=false,
		public readonly ?string $organisation=null,
	) {
	}//end __construct()
}//end class
