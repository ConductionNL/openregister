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
		$parts[] = 'user='.($config['dbuser'] ?? '');
		$parts[] = 'password='.($config['dbpassword'] ?? '');

		return 'pgsql:'.implode(';', $parts);
	}//end fromSystemConfig()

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
