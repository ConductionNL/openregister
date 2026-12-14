<?php

/**
 * Whether a stored secret is sealed by SecretAtRest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Support;

/**
 * The mark a sealed secret carries, and the check for it.
 *
 * A pure function over its argument. The webhook delivery and the repair step
 * that seals old secrets ask it without holding the crypto service that
 * SecretAtRest needs.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class SealedSecret {

	/**
	 * The prefix of every sealed value.
	 *
	 * @var string
	 */
	public const PREFIX = 'orenc:v1:';

	/**
	 * Whether a stored value is sealed.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function isSealed(mixed $value): bool {
		return is_string($value) === true && str_starts_with($value, self::PREFIX) === true;
	}//end isSealed()
}//end class
