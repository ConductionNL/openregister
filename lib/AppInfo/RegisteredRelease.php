<?php

/**
 * RegisteredRelease: which release's Application::register() this PHP process ran.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

/**
 * Remembers the version in appinfo/info.xml at the moment Application::register() ran.
 *
 * Nextcloud's own updater replaces the app's files and runs the new release's
 * migrations and repair steps in the process that already registered the old
 * release (#11363). {@see RefuseInProcessUpdate} compares
 * this version with the one now on disk to tell that case apart.
 *
 * Keep record() and version() as they are: in the updater's process the class
 * loaded by the OLD release answers for the new one.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
 */
final class RegisteredRelease {

	/**
	 * The version read when register() ran, or null when it has not run in this process.
	 *
	 * @var string|null
	 */
	private static ?string $version = null;

	/**
	 * Record the version in the given info.xml.
	 *
	 * @param string $infoXml Path to appinfo/info.xml.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public static function record(string $infoXml): void {
		$xml = false;
		if (is_readable($infoXml) === true) {
			$xml = file_get_contents($infoXml);
		}

		if (is_string($xml) === true && preg_match('#<version>\s*([^<\s]+)\s*</version>#', $xml, $match) === 1) {
			self::$version = $match[1];
			return;
		}

		self::$version = '';
	}//end record()

	/**
	 * The version recorded by register() in this process, or null when nothing was recorded.
	 *
	 * @return string|null The version.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public static function version(): ?string {
		return self::$version;
	}//end version()

	/**
	 * The version recorded by register() in this process, reached through an instance.
	 *
	 * Same value as {@see RegisteredRelease::version()}, for callers that should not reach the class statically.
	 *
	 * @return string|null The version, or null when nothing was recorded.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public function recorded(): ?string {
		return self::$version;
	}//end recorded()

	/**
	 * Forget the recorded version (tests only).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-an-update-that-runs-on-the-previous-releases-registrations-stops-before-it-changes-anything
	 */
	public static function reset(): void {
		self::$version = null;
	}//end reset()
}//end class
