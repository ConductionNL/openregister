<?php

/**
 * LiveDatabaseDsn builds a PDO DSN from Nextcloud's PostgreSQL settings only.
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

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LiveDatabaseDsn::class)]
class LiveDatabaseDsnTest extends TestCase {

	/**
	 * Nextcloud settings and the DSN they give.
	 *
	 * @return array<string, array{array<string, string>, string|null}>
	 */
	public static function settings(): array {
		$db = ['dbtype' => 'pgsql', 'dbname' => 'nextcloud', 'dbuser' => 'oc_admin', 'dbpassword' => 'secret'];

		return [
			'host only'          => [$db + ['dbhost' => 'db'], 'pgsql:host=db;dbname=nextcloud'],
			'host with port'     => [$db + ['dbhost' => '127.0.0.1:5433'], 'pgsql:host=127.0.0.1;port=5433;dbname=nextcloud'],
			'separate port'      => [$db + ['dbhost' => 'db', 'dbport' => '5434'], 'pgsql:host=db;port=5434;dbname=nextcloud'],
			'socket directory'   => [$db + ['dbhost' => 'localhost:/run/postgresql'], 'pgsql:host=/run/postgresql;dbname=nextcloud'],
			'empty host'         => [$db + ['dbhost' => ''], 'pgsql:host=localhost;dbname=nextcloud'],
			'sqlite'             => [['dbtype' => 'sqlite3', 'dbname' => 'owncloud'], null],
			'mysql'              => [['dbtype' => 'mysql', 'dbhost' => 'db', 'dbname' => 'nextcloud'], null],
			'pgsql without name' => [['dbtype' => 'pgsql', 'dbhost' => 'db'], null],
			'no Nextcloud'       => [[], null],
		];
	}//end settings()

	/**
	 * @param array<string, string> $config   Nextcloud's database settings.
	 * @param string|null           $expected The DSN, or null for none.
	 */
	#[DataProvider('settings')]
	public function testTheDsnFollowsNextcloudsPostgresSettings(array $config, ?string $expected): void {
		$this->assertSame($expected, LiveDatabaseDsn::fromSystemConfig(config: $config));
	}//end testTheDsnFollowsNextcloudsPostgresSettings()

	/**
	 * Passwords that would break a connection string when written into it.
	 *
	 * @return array<string, array{string}>
	 */
	public static function awkwardPasswords(): array {
		return [
			'angle, comma, ampersand' => ['l>4Co,&l'],
			'semicolon'               => ['a;b=c'],
			'single quote'            => ["it's"],
			'backslash'               => ['a\\b'],
			'space'                   => ['two words'],
			'double quote'            => ['say "hi"'],
		];
	}//end awkwardPasswords()

	#[DataProvider('awkwardPasswords')]
	public function testAPasswordWithSpecialCharactersStaysOutOfTheDsn(string $password): void {
		$config = ['dbtype' => 'pgsql', 'dbhost' => 'db', 'dbname' => 'nextcloud', 'dbuser' => 'oc_admin', 'dbpassword' => $password];

		$this->assertSame('pgsql:host=db;dbname=nextcloud', LiveDatabaseDsn::fromSystemConfig(config: $config));
		$this->assertSame(['oc_admin', $password], LiveDatabaseDsn::credentialsFromSystemConfig(config: $config));
	}//end testAPasswordWithSpecialCharactersStaysOutOfTheDsn()

	public function testNoCredentialsOutsidePostgres(): void {
		$this->assertSame([null, null], LiveDatabaseDsn::credentialsFromSystemConfig(config: ['dbtype' => 'mysql', 'dbname' => 'nextcloud']));
		$this->assertSame([null, null], LiveDatabaseDsn::credentialsFromSystemConfig(config: []));
	}//end testNoCredentialsOutsidePostgres()

	public function testTheVariableWinsOverNextcloud(): void {
		$before = getenv(LiveDatabaseDsn::VARIABLE);
		putenv(LiveDatabaseDsn::VARIABLE.'=pgsql:host=elsewhere;dbname=probe');
		try {
			$this->assertSame('pgsql:host=elsewhere;dbname=probe', LiveDatabaseDsn::pgsql());
		} finally {
			putenv(($before === false) ? LiveDatabaseDsn::VARIABLE : LiveDatabaseDsn::VARIABLE.'='.$before);
		}
	}//end testTheVariableWinsOverNextcloud()
}//end class
