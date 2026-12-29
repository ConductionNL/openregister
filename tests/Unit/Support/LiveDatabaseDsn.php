<?php

/**
 * The PostgreSQL database a live-database unit test may use.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use OCP\IConfig;
use OCP\Server;
use Throwable;

/**
 * Names the PostgreSQL database for the live Dutch-search tests.
 *
 * OPENREGISTER_TEST_PGSQL_DSN wins when it is set. Without it, a Nextcloud
 * installed on PostgreSQL (the pgsql PHPUnit job of CI) lends its own
 * database. That role cannot create temporary tables, so a test using it
 * creates a plain table under a name of its own and drops it afterwards.
 * Anything else (sqlite, MySQL, no Nextcloud) names no database, and the
 * tests skip as before.
 */
final class LiveDatabaseDsn {

	/**
	 * The variable that names the database explicitly.
	 */
	public const VARIABLE = 'OPENREGISTER_TEST_PGSQL_DSN';

	/**
	 * The PDO DSN of the PostgreSQL database, or null when there is none.
	 *
	 * @return string|null
	 */
	public static function pgsql(): ?string {
		$dsn = getenv(self::VARIABLE);
		if (is_string($dsn) === true && $dsn !== '') {
			return $dsn;
		}

		return self::fromSystemConfig(config: self::systemConfig());
	}//end pgsql()

	/**
	 * The PDO DSN for Nextcloud's own database when it is PostgreSQL.
	 *
	 * `dbhost` may carry a port (`db:5433`) or a socket directory
	 * (`localhost:/run/postgresql`); `dbport` is used when it has neither.
	 *
	 * @param array<string, string> $config dbtype, dbhost, dbport, dbname, dbuser, dbpassword.
	 *
	 * @return string|null
	 */
	public static function fromSystemConfig(array $config): ?string {
		if (($config['dbtype'] ?? '') !== 'pgsql' || ($config['dbname'] ?? '') === '') {
			return null;
		}

		$host = ($config['dbhost'] ?? '');
		$port = ($config['dbport'] ?? '');
		if (str_contains($host, ':') === true) {
			[$host, $after] = explode(':', $host, 2);
			$port           = $after;
		}

		if (str_starts_with($port, '/') === true) {
			$host = $port;
			$port = '';
		}

		if ($host === '') {
			$host = 'localhost';
		}

		$parts = ['host='.$host];
		if ($port !== '') {
			$parts[] = 'port='.$port;
		}

		$parts[] = 'dbname='.$config['dbname'];

		return 'pgsql:'.implode(';', $parts);
	}//end fromSystemConfig()

	/**
	 * The user and password to hand PDO next to the DSN.
	 *
	 * They stay out of the DSN because PDO turns every `;` in a DSN into a
	 * space and libpq splits on spaces, quotes and backslashes: a generated
	 * password such as `l>4Co,&l;x` would break the connection string. As
	 * constructor arguments PDO quotes them itself. With the variable set the
	 * DSN is the caller's whole business and no credentials are added.
	 *
	 * @return array{0: string|null, 1: string|null} The user and the password.
	 */
	public static function credentials(): array {
		$dsn = getenv(self::VARIABLE);
		if (is_string($dsn) === true && $dsn !== '') {
			return [null, null];
		}

		return self::credentialsFromSystemConfig(config: self::systemConfig());
	}//end credentials()

	/**
	 * The user and password of Nextcloud's PostgreSQL database.
	 *
	 * @param array<string, string> $config dbtype, dbname, dbuser, dbpassword.
	 *
	 * @return array{0: string|null, 1: string|null} The user and the password, null for none.
	 */
	public static function credentialsFromSystemConfig(array $config): array {
		if (($config['dbtype'] ?? '') !== 'pgsql' || ($config['dbname'] ?? '') === '') {
			return [null, null];
		}

		return [($config['dbuser'] ?? ''), ($config['dbpassword'] ?? '')];
	}//end credentialsFromSystemConfig()

	/**
	 * The installed Nextcloud's database settings, or nothing outside one.
	 *
	 * @return array<string, string>
	 */
	private static function systemConfig(): array {
		try {
			// A test-support lookup outside any container-built class: nothing can inject it.
			// phpcs:ignore -- see the line above.
			$config = Server::get(IConfig::class);
			$values = [];
			foreach (['dbtype', 'dbhost', 'dbport', 'dbname', 'dbuser', 'dbpassword'] as $key) {
				$values[$key] = (string) $config->getSystemValue($key, '');
			}

			return $values;
		} catch (Throwable) {
			return [];
		}
	}//end systemConfig()
}//end class
