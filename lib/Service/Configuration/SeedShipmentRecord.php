<?php

/**
 * What an import remembers about the seed objects it shipped: their version and content hash.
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

/**
 * The shipped version and content hash of each seed object, per app id.
 *
 * Both ledgers are built on first use and written once, at the end of an import.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class SeedShipmentRecord {
	/**
	 * The shipped version of each seed object, built on first use.
	 *
	 * @var SeedVersionLedger|null
	 */
	private ?SeedVersionLedger $versions = null;

	/**
	 * The hash of the content each seed object was last shipped with, built on first use.
	 *
	 * @var SeedVersionLedger|null
	 */
	private ?SeedVersionLedger $hashes = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig        $appConfig       The app config the ledgers are kept in.
	 * @param ShippedSeedContent $shippedContent The hasher of shipped seed content.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ShippedSeedContent $shippedContent,
	) {
	}//end __construct()

	/**
	 * Remember the hash of the content a seed object was shipped with, when the import knows its app.
	 *
	 * @param ListedSeed           $seed    The listed object's target; it has no key without an app.
	 * @param array<string, mixed> $shipped The seed as listed.
	 *
	 * @return void
	 */
	public function rememberContent(ListedSeed $seed, array $shipped): void
	{
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return;
		}

		$this->hashes()->recordVersions(
			appId: (string)$seed->appId,
			versions: [$seedKey => $this->shippedContent->hash(shipped: $shipped)]
		);
	}//end rememberContent()

	/**
	 * Remember the version a seed object was shipped at, when the import knows its app.
	 *
	 * @param ListedSeed $seed    The listed object's target; it has no key without an app.
	 * @param string     $version The shipped version.
	 *
	 * @return void
	 */
	public function rememberVersion(ListedSeed $seed, string $version): void
	{
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return;
		}

		$this->versions()->recordVersions(appId: (string)$seed->appId, versions: [$seedKey => $version]);
	}//end rememberVersion()

	/**
	 * The version a seed object was last shipped at.
	 *
	 * @param ListedSeed $seed The listed seed.
	 *
	 * @return string|null The remembered version, or null without a key or record.
	 */
	public function shippedVersion(ListedSeed $seed): ?string
	{
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return null;
		}

		return $this->versions()->shipped(appId: (string)$seed->appId, seed: $seedKey);
	}//end shippedVersion()

	/**
	 * The hash of the content a seed object was last shipped with.
	 *
	 * @param ListedSeed $seed The listed seed.
	 *
	 * @return string|null The remembered shipped content hash.
	 */
	public function shippedHash(ListedSeed $seed): ?string
	{
		$seedKey = $seed->seedKey();
		if ($seedKey === null) {
			return null;
		}

		return $this->hashes()->shipped(appId: (string)$seed->appId, seed: $seedKey);
	}//end shippedHash()

	/**
	 * Write the versions and hashes recorded since the last flush.
	 *
	 * @return void
	 */
	public function flush(): void
	{
		$this->versions()->flush();
		$this->hashes()->flush();
	}//end flush()

	/**
	 * The version ledger.
	 *
	 * @return SeedVersionLedger
	 */
	private function versions(): SeedVersionLedger
	{
		if ($this->versions === null) {
			$this->versions = new SeedVersionLedger(appConfig: $this->appConfig);
		}

		return $this->versions;
	}//end versions()

	/**
	 * The content-hash ledger.
	 *
	 * @return SeedVersionLedger
	 */
	private function hashes(): SeedVersionLedger
	{
		if ($this->hashes === null) {
			$this->hashes = new SeedVersionLedger(appConfig: $this->appConfig, prefix: 'imported_seed_hashes_');
		}

		return $this->hashes;
	}//end hashes()
}//end class
