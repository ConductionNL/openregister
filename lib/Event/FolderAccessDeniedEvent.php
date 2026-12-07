<?php

/**
 * OpenRegister FolderAccessDeniedEvent
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Service\File\FolderAccessDenial;
use OCP\EventDispatcher\Event;

/**
 * A folder bind was refused. Dispatched right before the refusal is thrown;
 * the Compliance area records it on the audit trail (`folder_access_denied`).
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderAccessDeniedEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param FolderAccessDenial $denial The refused bind and the reason.
	 */
	public function __construct(
		private readonly FolderAccessDenial $denial,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * The refused bind and the reason.
	 *
	 * @return FolderAccessDenial
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function getDenial(): FolderAccessDenial {
		return $this->denial;
	}//end getDenial()
}//end class
