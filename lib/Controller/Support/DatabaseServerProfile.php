<?php

/**
 * The database server behind this instance, with its vector-search advice.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/production-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Reads the type, version and extensions of the database server.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class DatabaseServerProfile {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * What is known about the active database server.
	 *
	 * @return array<string, mixed> Its type, version, platform, vector-search advice and extensions.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function describe(): array {
		$platformName = $this->platformName();
		$profile = $this->forPlatform(platformName: $platformName);

		return [
			'type' => $profile['type'],
			'version' => $profile['version'],
			'platform' => $platformName,
			'vectorSupport' => $profile['vectorSupport'],
			'recommendedPlugin' => $profile['recommendedPlugin'],
			'performanceNote' => $profile['performanceNote'],
			'extensions' => $profile['extensions'],
		];
	}//end describe()

	/**
	 * The name of the active database platform.
	 *
	 * The platform instance from getDatabasePlatform() is deliberately not type hinted.
	 *
	 * @return string The platform name, or 'unknown'.
	 */
	private function platformName(): string {
		$platform = $this->db->getDatabasePlatform();
		if (method_exists($platform, 'getName') === true) {
			return $platform->getName();
		}

		return 'unknown';
	}//end platformName()

	/**
	 * The database type, version, extensions and vector-search advice for a platform.
	 *
	 * @param string $platformName The active platform's name.
	 *
	 * @return array{type: string, version: string, vectorSupport: bool, recommendedPlugin: string|null,
	 *     performanceNote: string|null, extensions: list<array{name: mixed, version: mixed}>}
	 */
	private function forPlatform(string $platformName): array {
		if (strpos($platformName, 'mysql') !== false || strpos($platformName, 'mariadb') !== false) {
			return $this->mysql();
		}

		if (strpos($platformName, 'postgres') !== false) {
			return $this->postgres();
		}

		if (strpos($platformName, 'sqlite') !== false) {
			return array_replace(self::profile(name: 'unknown'), self::profile(name: 'sqlite'));
		}

		return self::profile(name: 'unknown');
	}//end forPlatform()

	/**
	 * The profile of a MySQL or MariaDB server.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private function mysql(): array {
		$profile = array_replace(self::profile(name: 'unknown'), self::profile(name: 'mysql'));
		try {
			$version = $this->serverVersion();
			$profile['type'] = $this->mysqlFlavour(version: $version);
			$profile['version'] = $this->semanticVersion(version: $version);
		} catch (Exception $e) {
			// Reported as MySQL/MariaDB of unknown version.
			$this->logUnreadMysqlVersion(error: $e);
		}

		return $profile;
	}//end mysql()

	/**
	 * Note that the MySQL or MariaDB server version could not be read.
	 *
	 * @param Exception $error The failure.
	 *
	 * @return void
	 */
	private function logUnreadMysqlVersion(Exception $error): void {
		$this->logger->debug(
			message: '[DatabaseServerProfile] Could not read the MySQL server version',
			context: [
				'exception' => $error->getMessage(),
			]
		);
	}//end logUnreadMysqlVersion()

	/**
	 * Which of MySQL and MariaDB a server version string names.
	 *
	 * @param mixed $version The server version string, as the driver answers it.
	 *
	 * @return string 'MariaDB' or 'MySQL'.
	 */
	private function mysqlFlavour(mixed $version): string {
		if (stripos($version, 'MariaDB') !== false) {
			return 'MariaDB';
		}

		return 'MySQL';
	}//end mysqlFlavour()

	/**
	 * The x.y.z part of a server version string, or the whole string when it has none.
	 *
	 * @param mixed $version The server version string, as the driver answers it.
	 *
	 * @return string The version.
	 */
	private function semanticVersion(mixed $version): string {
		preg_match('/\d+\.\d+\.\d+/', $version, $matches);
		return $matches[0] ?? $version;
	}//end semanticVersion()

	/**
	 * The profile of a PostgreSQL server, with its installed extensions and pgvector status.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private function postgres(): array {
		$version = $this->postgresVersion();
		$extensions = $this->postgresExtensions();
		$profile = array_replace(self::profile(name: 'unknown'), self::profile(name: 'postgres'), ['version' => $version, 'extensions' => $extensions]);
		if (in_array('vector', array_column($extensions, 'name'), true) === true) {
			return array_replace($profile, self::profile(name: 'pgvector'));
		}

		return $profile;
	}//end postgres()

	/**
	 * The PostgreSQL version number.
	 *
	 * @return string The version, or 'Unknown'.
	 */
	private function postgresVersion(): string {
		try {
			preg_match('/PostgreSQL (\d+\.\d+)/', $this->serverVersion(), $matches);
			return ($matches[1] ?? 'Unknown');
		} catch (Exception $e) {
			return 'Unknown';
		}
	}//end postgresVersion()

	/**
	 * The database server's version string.
	 *
	 * @return mixed The result of SELECT VERSION().
	 */
	private function serverVersion() {
		$stmt = $this->db->prepare('SELECT VERSION()');
		$result = $stmt->execute();
		return $result->fetchOne();
	}//end serverVersion()

	/**
	 * The installed PostgreSQL extensions; what was read before a failure when the catalog breaks.
	 *
	 * @return list<array{name: mixed, version: mixed}>
	 */
	private function postgresExtensions(): array {
		$extensions = [];
		try {
			$stmt = $this->db->prepare('SELECT extname, extversion FROM pg_extension ORDER BY extname');
			$result = $stmt->execute();
			while (is_array($row = $result->fetch()) === true) {
				$extensions[] = ['name' => $row['extname'], 'version' => $row['extversion']];
			}
		} catch (Exception $e) {
			$context = ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()];
			$this->logger->warning(message: '[SettingsController] Failed to fetch PostgreSQL extensions', context: $context);
		}

		return $extensions;
	}//end postgresExtensions()

	/**
	 * One of the profile tables, read once per process from database-server-profiles.json beside this class.
	 *
	 * `unknown` is what is reported for a platform nothing is known about; `sqlite`, `mysql` and
	 * `postgres` hold each platform's vector-search advice, laid over `unknown`; `pgvector` holds
	 * what changes for PostgreSQL once pgvector is installed.
	 *
	 * @param string $name The table: unknown, sqlite, mysql, postgres or pgvector.
	 *
	 * @return array<string, mixed> The table.
	 */
	private static function profile(string $name): array {
		static $profiles = null;
		if ($profiles === null) {
			$profiles = json_decode((string) file_get_contents(__DIR__ . '/database-server-profiles.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $profiles[$name];
	}//end profile()
}//end class
