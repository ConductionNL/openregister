<?php

/**
 * SeedEntryStager: drafts one seed entry into a set, unless the instance already holds the key.
 *
 * The address half of {@see ConfigurationSeedService}: it turns a provider's seed
 * entry (or an instance-wide default's key) into a configuration address, answers
 * whether the instance already holds that key, and drafts the value.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/settings-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationDraftSet;

/**
 * Drafts seed entries into a set, skipping keys the instance already holds.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ConfigurationLayer is a closed
 * vocabulary of compile-time constants.
 *
 * @spec openspec/specs/settings-management/spec.md
 */
final class SeedEntryStager {

	/**
	 * An outcome for a key that was drafted.
	 */
	public const SEEDED = 'seeded';

	/**
	 * An outcome for a key that was left alone.
	 */
	public const SKIPPED = 'skipped';

	/**
	 * Constructor.
	 *
	 * @param ConfigurationDraftsInterface $drafts The draft half of the lifecycle.
	 * @param ConfigurationValueStore      $store  The live values.
	 */
	public function __construct(
		private readonly ConfigurationDraftsInterface $drafts,
		private readonly ConfigurationValueStore $store,
	) {
	}//end __construct()

	/**
	 * The draft target for an instance-wide key in the given set.
	 *
	 * @param ConfigurationDraftSet $set       The set the value is drafted into.
	 * @param string                $configKey The configuration key.
	 *
	 * @return ConfigurationDraftTarget The set and the instance-layer address.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-the-settings-facade-writes-drafts-and-seeds-defaults-from-an-administered-action-req-cad-006
	 */
	public function instanceTarget(ConfigurationDraftSet $set, string $configKey): ConfigurationDraftTarget {
		$address = new ConfigurationAddress(layer: ConfigurationLayer::INSTANCE, layerRef: null, configKey: $configKey);

		return new ConfigurationDraftTarget(setUuid: (string) $set->getUuid(), address: $address);
	}//end instanceTarget()

	/**
	 * Stage one provider entry, unless it names no valid address or the instance already sets it.
	 *
	 * @param ConfigurationDraftSet $set   The set being filled.
	 * @param mixed                 $entry The provider's entry.
	 *
	 * @return array{0: string, 1: array<string, mixed>} Whether it was seeded or skipped, and its row.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-the-settings-facade-writes-drafts-and-seeds-defaults-from-an-administered-action-req-cad-006
	 */
	public function stage(ConfigurationDraftSet $set, mixed $entry): array {
		$address = self::addressOf(entry: $entry);
		if ($address === null) {
			return self::skipped(key: (string) ($entry['configKey'] ?? ''), reason: 'the provider gave no valid layer, reference and key for it');
		}

		if ($this->isSet(address: $address) === true) {
			return self::skipped(key: $address->configKey, reason: 'this instance already sets it');
		}

		$this->drafts->draftValue(target: new ConfigurationDraftTarget(setUuid: (string) $set->getUuid(), address: $address), value: $entry['value']);

		return [self::SEEDED, ['key' => $address->configKey, 'layer' => $address->layer, 'layerRef' => $address->layerRef, 'value' => $entry['value']]];
	}//end stage()

	/**
	 * Whether the instance already holds a value at this address.
	 *
	 * @param ConfigurationAddress $address The address.
	 *
	 * @return bool Whether a live value is present.
	 *
	 * @spec openspec/specs/settings-management/spec.md#requirement-the-settings-facade-writes-drafts-and-seeds-defaults-from-an-administered-action-req-cad-006
	 */
	public function isSet(ConfigurationAddress $address): bool {
		return $this->store->read(layer: $address->layer, layerRef: $address->layerRef, configKey: $address->configKey)->present === true;
	}//end isSet()

	/**
	 * A skipped outcome.
	 *
	 * @param string $key    The key that was left alone.
	 * @param string $reason Why.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The outcome.
	 */
	private static function skipped(string $key, string $reason): array {
		return [self::SKIPPED, ['key' => $key, 'reason' => $reason]];
	}//end skipped()

	/**
	 * The address a provider's entry names, or null when it names none that exists.
	 *
	 * The instance layer takes no reference; every other layer needs one.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return ConfigurationAddress|null
	 */
	private static function addressOf(mixed $entry): ?ConfigurationAddress {
		if (is_array($entry) === false || array_key_exists('value', $entry) === false) {
			return null;
		}

		$layer = (string) ($entry['layer'] ?? '');
		if (in_array($layer, ConfigurationLayer::ORDER, true) === false) {
			return null;
		}

		return self::addressAt(layer: $layer, entry: $entry);
	}//end addressOf()

	/**
	 * The address of an entry on a known layer, or null when its key or (off the instance layer) its reference is empty.
	 *
	 * @param string               $layer The layer, one of ConfigurationLayer::ORDER.
	 * @param array<string, mixed> $entry The provider's entry.
	 *
	 * @return ConfigurationAddress|null
	 */
	private static function addressAt(string $layer, array $entry): ?ConfigurationAddress {
		$configKey = trim((string) ($entry['configKey'] ?? ''));
		$layerRef  = self::layerRefOf(layer: $layer, entry: $entry);
		if ($configKey === '' || $layerRef === '') {
			return null;
		}

		return new ConfigurationAddress(layer: $layer, layerRef: $layerRef, configKey: $configKey);
	}//end addressAt()

	/**
	 * The trimmed reference an entry gives: null on the instance layer, '' when it is not a string.
	 *
	 * @param string               $layer The layer, one of ConfigurationLayer::ORDER.
	 * @param array<string, mixed> $entry The provider's entry.
	 *
	 * @return string|null
	 */
	private static function layerRefOf(string $layer, array $entry): ?string {
		if ($layer === ConfigurationLayer::INSTANCE) {
			return null;
		}

		$layerRef = ($entry['layerRef'] ?? null);
		if (is_string($layerRef) === false) {
			return '';
		}

		return trim($layerRef);
	}//end layerRefOf()
}//end class
