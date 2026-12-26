<?php

/**
 * OpenRegister Search Backend Settings Handler
 *
 * This file contains the handler class for managing search backend configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-database-backed-search-architecture
 */

namespace OCA\OpenRegister\Service\Settings;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\AccentFoldingStateInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SearchBackendSettingsInterface;

/**
 * Handler for search backend settings operations.
 *
 * This handler reports the active search backend. Since the external Solr and
 * Elasticsearch backends were removed, the built-in database (Magic-Tables)
 * search is the sole backend.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */
class SearchBackendHandler implements SearchBackendSettingsInterface {

	/**
	 * Build the handler.
	 *
	 * The accent folding state is optional so the handler still reports the
	 * backend when built without it; accent folding then reads as unavailable.
	 *
	 * @param AccentFoldingStateInterface|null $accentFolding The choice and the database's ability to fold (Core).
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	public function __construct(
		private readonly ?AccentFoldingStateInterface $accentFolding = null,
	) {
	}//end __construct()

	/**
	 * Get search backend configuration.
	 *
	 * The external Solr/Elasticsearch backends were removed; the built-in
	 * database (Magic-Tables) search is the only backend.
	 *
	 * It also reports whether object search ignores accents: `enabled` (the
	 * administrator's choice, on by default), `available` (whether this
	 * database can) and `reason` (why not, '' when it can).
	 *
	 * @return array Backend configuration with 'active', 'available' and 'accentInsensitive' keys.
	 *
	 * @throws \RuntimeException If backend configuration retrieval fails.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-database-backed-search-architecture
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function getSearchBackendConfig(): array {
		return [
			'active' => 'database',
			'available' => ['database'],
			'accentInsensitive' => $this->accentInsensitive(),
		];
	}//end getSearchBackendConfig()

	/**
	 * The accent folding state: enabled, available and the reason it is not.
	 *
	 * @return array{enabled: bool, available: bool, reason: string}
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	public function accentInsensitive(): array {
		$reason    = $this->unavailableReason();
		$available = ($reason === '');
		$enabled   = false;
		if ($this->accentFolding !== null) {
			$enabled = $this->accentFolding->enabled();
		}

		return [
			'enabled' => ($enabled === true && $available === true),
			'available' => $available,
			'reason' => $reason,
		];
	}//end accentInsensitive()

	/**
	 * Switch accent-insensitive search on.
	 *
	 * Where the database cannot fold accents this is refused, naming the reason.
	 *
	 * @return array{enabled: bool, available: bool, reason: string} The state afterwards.
	 *
	 * @throws InvalidArgumentException When it is unavailable, or without app config.
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function enableAccentInsensitive(): array {
		$this->requireAccentFoldingStore();

		$reason = $this->unavailableReason();
		if ($reason !== '') {
			throw new InvalidArgumentException('Accent-insensitive search is not available: ' . $reason . '.');
		}

		$this->accentFolding->store(enabled: true);

		return $this->accentInsensitive();
	}//end enableAccentInsensitive()

	/**
	 * Switch accent-insensitive search off.
	 *
	 * @return array{enabled: bool, available: bool, reason: string} The state afterwards.
	 *
	 * @throws InvalidArgumentException When there is no app config to store the setting in.
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function disableAccentInsensitive(): array {
		$this->requireAccentFoldingStore();

		$this->accentFolding->store(enabled: false);

		return $this->accentInsensitive();
	}//end disableAccentInsensitive()

	/**
	 * Refuse when there is no app config to store the accent setting in.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the setting cannot be stored.
	 */
	private function requireAccentFoldingStore(): void {
		if ($this->accentFolding === null) {
			throw new InvalidArgumentException('The search settings cannot be stored.');
		}
	}//end requireAccentFoldingStore()

	/**
	 * Why the database cannot fold accents, or '' when it can.
	 *
	 * @return string
	 */
	private function unavailableReason(): string {
		if ($this->accentFolding === null) {
			return AccentFoldingStateInterface::REASON_UNSUPPORTED;
		}

		return $this->accentFolding->unavailableReason();
	}//end unavailableReason()
}//end class
