<?php

/**
 * OpenRegister ShippedDescriptorFiles
 *
 * Finds the register descriptors an installed app ships in its
 * `lib/Settings` directory, reads the ones that declare registers, names the
 * app that owns each, and picks the real or mock descriptor declaring a slug.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The descriptor discovery of {@see RegisterDescriptorService}.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
final class ShippedDescriptorFiles {

	/**
	 * App-relative directory every fleet app keeps its descriptors in.
	 *
	 * @var string
	 */
	private const DESCRIPTOR_DIR = '/lib/Settings';

	/**
	 * Constructor.
	 *
	 * @param IAppManager     $appManager Resolves an installed app's path.
	 * @param LoggerInterface $logger     Records unreadable descriptors.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The ids of the installed apps whose descriptors can be read.
	 *
	 * @return list<string> The app ids.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function installedApps(): array {
		return array_values($this->appManager->getInstalledApps());
	}//end installedApps()

	/**
	 * Every register descriptor one app ships.
	 *
	 * A descriptor is recognised by SHAPE — an OpenAPI document carrying
	 * `components.registers` — not by filename. The filenames vary across the
	 * fleet (`flow_register.json`, `credential-providers.json`,
	 * `credential-providers.json`), and a `*_register.json` glob would
	 * quietly omit the ones that do not match, shrinking the inventory instead of
	 * failing. That is the same invisibility this service exists to fix, one
	 * level up.
	 *
	 * @param string $appId The app to scan.
	 *
	 * @return array<int, array{file: string, data: array<string, mixed>, registers: array<string, mixed>}> Descriptors found.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function descriptorsFor(string $appId): array {
		$found = [];
		foreach ($this->descriptorFiles(appId: $appId) as $file) {
			$descriptor = $this->readDescriptor(file: $file);
			if ($descriptor !== null) {
				$found[] = $descriptor + ['owner' => $this->ownerOf(appId: $appId, descriptor: $descriptor)];
			}
		}

		return $found;
	}//end descriptorsFor()

	/**
	 * The descriptor of the given kind (mock or real) that declares a slug.
	 *
	 * @param ShippedRegister $register The app whose descriptors are read and the register slug.
	 * @param bool            $mock     True for the mock descriptor, false for the real one.
	 *
	 * @return array<string, mixed>|null The descriptor, or null when none declares the slug.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function descriptorFor(ShippedRegister $register, bool $mock): ?array {
		foreach ($this->descriptorsFor(appId: $register->appId) as $descriptor) {
			$isMock = (($descriptor['data']['x-openregister']['type'] ?? '') === 'mock');
			if ($isMock === $mock && $this->declaresSlug(descriptor: $descriptor, slug: $register->slug) === true) {
				return $descriptor;
			}
		}

		return null;
	}//end descriptorFor()

	/**
	 * The app a descriptor's rows are attributed to.
	 *
	 * ATTRIBUTED TO THE APP THAT DECLARES IT, not to the directory it
	 * was found in. A descriptor shipped inside OpenRegister's own
	 * lib/Settings may declare a different `app`, and filing it under
	 * `openregister` names the wrong owner. An inventory exists to tell
	 * somebody whose problem a row is.
	 *
	 * @param string                                                                          $appId      The app the descriptor was found in.
	 * @param array{file: string, data: array<string, mixed>, registers: array<string, mixed>} $descriptor The descriptor.
	 *
	 * @return string The owning app id.
	 */
	private function ownerOf(string $appId, array $descriptor): string {
		$owner = (string)($descriptor['data']['x-openregister']['app'] ?? $appId);
		if ($owner === '') {
			$owner = $appId;
		}

		return $owner;
	}//end ownerOf()

	/**
	 * The JSON files in an app's descriptor directory; none when it has no such directory.
	 *
	 * @param string $appId The app to scan.
	 *
	 * @return array<int, string> Absolute file paths.
	 */
	private function descriptorFiles(string $appId): array {
		try {
			$dir = $this->appManager->getAppPath($appId) . self::DESCRIPTOR_DIR;
		} catch (Throwable $e) {
			return [];
		}

		if (is_dir($dir) === false) {
			return [];
		}

		$files = glob($dir . '/*.json');
		if ($files === false) {
			return [];
		}

		return $files;
	}//end descriptorFiles()

	/**
	 * Read one file as a register descriptor, or null when it is not one.
	 *
	 * @param string $file The file path.
	 *
	 * @return array{file: string, data: array<string, mixed>, registers: array<string, mixed>}|null The descriptor.
	 */
	private function readDescriptor(string $file): ?array {
		$data = json_decode((string)file_get_contents($file), true);
		if (is_array($data) === false) {
			$this->logger->debug('[RegisterDescriptorService] not JSON, skipped: ' . $file);
			return null;
		}

		$registers = ($data['components']['registers'] ?? null);
		if (is_array($registers) === false || $registers === []) {
			return null;
		}

		return ['file' => basename($file), 'data' => $data, 'registers' => $registers];
	}//end readDescriptor()

	/**
	 * Whether a descriptor declares a register slug, case-insensitively.
	 *
	 * @param array{file: string, data: array<string, mixed>, registers: array<string, mixed>} $descriptor The descriptor.
	 * @param string                                                                          $slug       The register slug.
	 *
	 * @return bool True when one of its register keys matches.
	 */
	private function declaresSlug(array $descriptor, string $slug): bool {
		foreach (array_keys($descriptor['registers']) as $declared) {
			if (strtolower((string)$declared) === strtolower($slug)) {
				return true;
			}
		}

		return false;
	}//end declaresSlug()
}//end class
