<?php

/**
 * OpenRegister draft expiry services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Service\Object\DraftExpiryInterface;
use OCA\OpenRegister\Service\Object\DraftRemovalFrameInterface;

/**
 * What removes expired drafts and the frame that names the job in each removal's audit entry.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
 */
final class DraftExpiryServices {
	/**
	 * Bundle the services.
	 *
	 * @param DraftExpiryInterface       $expiry Removes the expired drafts.
	 * @param DraftRemovalFrameInterface $frame  Names the job in the audit entry of each removed draft.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-one-background-job-must-remove-drafts-past-their-schemas-lifetime
	 */
	public function __construct(
		public readonly DraftExpiryInterface $expiry,
		public readonly DraftRemovalFrameInterface $frame,
	) {
	}//end __construct()
}//end class
