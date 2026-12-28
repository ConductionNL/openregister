<?php

/**
 * ShippedDescriptorFiles — the register descriptors one installed app ships.
 *
 * Finds an app's `lib/Settings/*.json` files and reads the ones that declare at
 * least one register. Split out of RegisterDescriptorService, which decides what
 * to do with them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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
 * Reads the register descriptors an app ships.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
class ShippedDescriptorFiles {

	/**
	 * App-relative directory every fleet app keeps its descriptors in.
	 *
	 * @var string
	 */
	private const DESCRIPTOR_DIR = '/lib/Settings';

	/**
	 * Constructor.
	 *
	 * @param IAppManager     $appManager Resolves an app's path.
	 * @param LoggerInterface $logger     Records unreadable descriptors.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every descriptor of an app that declares at least one register.
	 *
	 * @param string $appId The app whose descriptors are read.
	 *
	 * @return array<int, array{file: string, data: array<string, mixed>, registers: array<string, mixed>}>
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function read(string $appId): array {
		$found = [];
		foreach ($this->files(appId: $appId) as $file) {
			$descriptor = $this->readOne(file: $file);
			if ($descriptor !== null) {
				$found[] = $descriptor;
			}
		}

		return $found;
	}//end read()

	/**
	 * The JSON files in an app's descriptor directory; none for an app without a path or directory.
	 *
	 * @param string $appId The app.
	 *
	 * @return string[]
	 */
	private function files(string $appId): array {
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
	}//end files()

	/**
	 * One descriptor file, or null when it is not JSON or declares no register.
	 *
	 * @param string $file Absolute path of the file.
	 *
	 * @return array{file: string, data: array<string, mixed>, registers: array<string, mixed>}|null
	 */
	private function readOne(string $file): ?array {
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
	}//end readOne()
}//end class
