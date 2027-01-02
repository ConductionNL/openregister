<?php

/**
 * Who asked for a reveal-only identifier match, and through which app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * The user and the app behind one identifier match.
 *
 * Either may be '' (a call without a user, or an app that did not say).
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
final class IdentifierMatchCaller {
	/**
	 * Name the caller.
	 *
	 * @param string $userId     Who asked ('' for a call without a user).
	 * @param string $callingApp The app that asked ('' when it did not say).
	 */
	public function __construct(
		public readonly string $userId,
		public readonly string $callingApp,
	) {
	}//end __construct()
}//end class
