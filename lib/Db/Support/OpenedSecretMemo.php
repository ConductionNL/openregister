<?php

/**
 * Opened secrets remembered across requests in this server's APCu.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Support;

use OCP\IConfig;

/**
 * Remembers what a sealed value opens to, so a consumer-token request does not decrypt its secret again.
 *
 * Every consumer-token request opens the consumer's stored secret, and
 * Nextcloud's ICrypto::decrypt derives its key with PBKDF2 each time: a
 * visible share of the CPU of a read. The opened value is remembered under a
 * hash of the sealed value (its random IV makes every sealing unique, so a
 * changed secret is a different key and nothing needs invalidating) and of
 * the instance id (two instances sharing one APCu never see each other's).
 *
 * Only in APCu: process memory of this server, readable only by PHP code that
 * can read config.php's secret and the database anyway. Never in a network
 * cache (Redis, Memcached), whatever memcache.local says. Without APCu nothing
 * is remembered. A value that cannot be opened is never remembered.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class OpenedSecretMemo {

	/**
	 * How long an opened value is remembered, in seconds.
	 *
	 * @var int
	 */
	public const TTL = 3600;

	/**
	 * The key prefix in APCu.
	 *
	 * @var string
	 */
	private const PREFIX = 'openregister-opened-secret:';

	/**
	 * Keeps this instance's entries apart from another instance on the same APCu.
	 *
	 * @var string
	 */
	private readonly string $scope;

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Gives the instance id.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(IConfig $config) {
		$this->scope = $config->getSystemValueString('instanceid', '');
	}//end __construct()

	/**
	 * The remembered opened value of a sealed value, or null.
	 *
	 * @param string $sealed The sealed value as stored.
	 *
	 * @return string|null The opened value, or null when none is remembered.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function get(string $sealed): ?string {
		if (self::available() === false) {
			return null;
		}

		$success = false;
		$found   = apcu_fetch($this->key(sealed: $sealed), $success);
		if ($success === true && is_string($found) === true) {
			return $found;
		}

		return null;
	}//end get()

	/**
	 * Remember what a sealed value opened to.
	 *
	 * @param string $sealed The sealed value as stored.
	 * @param string $opened The opened value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function put(string $sealed, string $opened): void {
		if (self::available() === true) {
			apcu_store($this->key(sealed: $sealed), $opened, self::TTL);
		}
	}//end put()

	/**
	 * The APCu key of a sealed value.
	 *
	 * @param string $sealed The sealed value.
	 *
	 * @return string The key.
	 */
	private function key(string $sealed): string {
		return self::PREFIX.hash('sha256', $this->scope."\0".$sealed);
	}//end key()

	/**
	 * Whether APCu is there to remember anything in.
	 *
	 * @return bool True when APCu is enabled.
	 */
	private static function available(): bool {
		return function_exists('apcu_enabled') === true && apcu_enabled() === true;
	}//end available()
}//end class
