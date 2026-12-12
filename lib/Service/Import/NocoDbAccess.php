<?php

/**
 * NocoDbAccess: where and as whom one NocoDB base is read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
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

namespace OCA\OpenRegister\Service\Import;

/**
 * The checked address, base id and token of one read, carried together.
 *
 * The token only lives for the read: this object is never stored or logged.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class NocoDbAccess {

	/**
	 * Constructor.
	 *
	 * @param string $address The checked address without a trailing slash.
	 * @param string $baseId  The checked base id, also named in messages.
	 * @param string $token   The personal API token.
	 */
	public function __construct(
		public readonly string $address,
		public readonly string $baseId,
		public readonly string $token,
	) {
	}//end __construct()
}//end class
