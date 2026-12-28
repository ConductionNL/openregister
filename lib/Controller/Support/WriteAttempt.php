<?php

/**
 * OpenRegister WriteAttempt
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * A write the archival controller attempted: what it tried, and the log context that identifies it.
 *
 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
 */
final class WriteAttempt {

	/**
	 * Constructor.
	 *
	 * @param string               $action  What was tried, after "Failed to " ("release legal hold").
	 * @param array<string, mixed> $context Log context naming what it was tried on.
	 */
	public function __construct(
		public readonly string $action,
		public readonly array $context=[],
	) {
	}//end __construct()

	/**
	 * The failure message: "Failed to release legal hold".
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	public function failure(): string {
		return 'Failed to '.$this->action;
	}//end failure()
}//end class
