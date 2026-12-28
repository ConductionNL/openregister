<?php

/**
 * OpenRegister HeldAccessLink
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * A stored access link as a caller outside Core sees it: its id, uuid, address and whether it is revoked.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class HeldAccessLink {

	/**
	 * Constructor.
	 *
	 * @param int    $id      The row id.
	 * @param string $uuid    The link's uuid.
	 * @param string $url     The address the link opens.
	 * @param bool   $revoked Whether the link has been revoked.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $uuid,
		public readonly string $url,
		public readonly bool $revoked,
	) {
	}//end __construct()
}//end class
