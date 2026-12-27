<?php

/**
 * The versions and content hashes the listed seed objects were last shipped with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Remembers what an app last shipped for each listed seed object.
 *
 * Two ledgers in the app config: the version each seed was last shipped at,
 * and the hash of the content it was last shipped with. The import reads
 * them to tell an untouched seed from one an administrator edited, and
 * writes them once at the end of an import ({@see flush()}). A seed without
 * a key (an import that knows no app) is never remembered.
 *
 * Moved out of ImportHandler unchanged; the ledgers are still made on first use.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ShippedSeedMemory
{

	/**
	 * The ledger of the versions the seed objects were last shipped at, once made.
	 *
	 * @var SeedVersionLedger|null
	 */
	private ?SeedVersionLedger $versions = null;

	/**
	 * The ledger of the hashes of the content the seed objects were last shipped with, once made.
	 *
	 * @var SeedVersionLedger|null
	 */
	private ?SeedVersionLedger $hashes = null;

	/**
	 * Hashes shipped content; it keeps no state.
	 *
	 * @var ShippedSeedContent
	 */
	private readonly ShippedSeedContent $shippedContent;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig Where the ledgers are kept.
	 * @param LoggerInterface $logger    The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger
	) {
		$this->shippedContent = new ShippedSeedContent();
	}//end __construct()

	/**
	 * The shipped content remembered for a listed seed, or null when it has no seed key or none is remembered.
	 *
	 * @param ListedSeed $seed The listed seed.
	 *
	 * @return string|null The remembered shipped content hash.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function remembered(ListedSeed $seed): ?string {
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return null;
		}

		return $this->hashes()->shipped(appId: (string)$seed->appId, seed: $seedKey);
	}//end remembered()

	/**
	 * Remember the hash of the content a seed object was shipped with, when the import knows its app.
	 *
	 * @param ListedSeed           $seed    The listed object's target; it has no key without an app.
	 * @param array<string, mixed> $shipped The seed as listed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function rememberContent(ListedSeed $seed, array $shipped): void {
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return;
		}

		$this->hashes()->recordVersions(appId: (string)$seed->appId, versions: [$seedKey => $this->shippedContent->hash(shipped: $shipped)]);
	}//end rememberContent()

	/**
	 * Remember the version a seed object was shipped at, when the import knows its app.
	 *
	 * @param ListedSeed $seed    The listed object's target; it has no key without an app.
	 * @param string     $version The shipped version.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function rememberVersion(ListedSeed $seed, string $version): void {
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return;
		}

		$this->versions()->recordVersions(appId: (string)$seed->appId, versions: [$seedKey => $version]);
	}//end rememberVersion()

	/**
	 * Remember the shipped content of a listed object whose update was skipped, and log the skip.
	 *
	 * @param ListedSeed           $seed   The listed seed.
	 * @param array<string, mixed> $listed The listed object's data, existing object and versions.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function skip(ListedSeed $seed, array $listed): void {
		$this->rememberContent(seed: $seed, shipped: $listed['data']);
		if ($listed['shipped'] === null) {
			$this->rememberVersion(seed: $seed, version: (string)$listed['importedVersion']);
		}

		$this->logSkippedUpdate(seed: $seed, listed: $listed);
	}//end skip()

	/**
	 * The version a listed seed was last shipped at, or null when it has no seed key or none is remembered.
	 *
	 * @param ListedSeed $seed The listed seed.
	 *
	 * @return string|null The shipped version.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function shippedVersion(ListedSeed $seed): ?string {
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return null;
		}

		return $this->versions()->shipped(appId: (string)$seed->appId, seed: $seedKey);
	}//end shippedVersion()

	/**
	 * Write the versions and hashes the import remembered, once per import rather than once per seed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function flush(): void {
		$this->versions()->flush();
		$this->hashes()->flush();
	}//end flush()

	/**
	 * Log, at debug level, a listed object whose update was skipped because its version is not higher.
	 *
	 * @param ListedSeed $seed   The listed seed.
	 * @param array      $listed The listed object: imported, existing and shipped versions.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function logSkippedUpdate(ListedSeed $seed, array $listed): void {
		$this->logger->debug(
			message: '[ImportHandler] Skipped object update: imported version not higher',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'slug' => $seed->slug,
				'register' => $seed->register->getId(),
				'schema' => $seed->schema->getId(),
				'importedVersion' => $listed['importedVersion'],
				'existingVersion' => $listed['existingVersion'],
				'shippedVersion' => $listed['shipped'],
			]
		);
	}//end logSkippedUpdate()

	/**
	 * The ledger of the versions the seed objects were last shipped at.
	 *
	 * @return SeedVersionLedger
	 */
	private function versions(): SeedVersionLedger {
		if ($this->versions === null) {
			$this->versions = new SeedVersionLedger(appConfig: $this->appConfig);
		}

		return $this->versions;
	}//end versions()

	/**
	 * The ledger of the hashes of the content the seed objects were last shipped with.
	 *
	 * @return SeedVersionLedger
	 */
	private function hashes(): SeedVersionLedger {
		if ($this->hashes === null) {
			$this->hashes = new SeedVersionLedger(appConfig: $this->appConfig, prefix: 'imported_seed_hashes_');
		}

		return $this->hashes;
	}//end hashes()
}//end class
