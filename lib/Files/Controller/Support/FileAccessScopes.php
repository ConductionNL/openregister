<?php

/**
 * OpenRegister file access scopes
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

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Files\Service\File\FileChangeScope;
use OCA\OpenRegister\Files\Service\File\FileReadScope;

/**
 * The object rules a caller's file access is checked against: reading an object's
 * file, and adding a file beside it. Either may be absent, as when not wired.
 *
 * @spec openspec/specs/api-test-coverage/spec.md
 */
final class FileAccessScopes {
	/**
	 * Bundle the scopes.
	 *
	 * @param ?FileReadScope   $read   The object read rule for an object's file.
	 * @param ?FileChangeScope $change The object rule for adding a file beside an object's file.
	 *
	 * @spec openspec/specs/api-test-coverage/spec.md
	 */
	public function __construct(
		public readonly ?FileReadScope $read = null,
		public readonly ?FileChangeScope $change = null,
	) {
	}//end __construct()
}//end class
