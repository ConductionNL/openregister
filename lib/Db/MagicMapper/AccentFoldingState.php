<?php

/**
 * AccentFoldingState: the accent folding choice and the database's ability to fold, behind the Core port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Kernel\Contracts\Core\AccentFoldingStateInterface;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and stores the choice through AccentFoldingSetting and asks MagicUnaccentProbe, built on first use,
 * exactly as the settings handler did before it reached them through the port.
 *
 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
 */
final class AccentFoldingState implements AccentFoldingStateInterface {

	/**
	 * Whether the database can fold accents; built on first use.
	 *
	 * @var MagicUnaccentProbe|null
	 */
	private ?MagicUnaccentProbe $probe = null;

	/**
	 * Build the state.
	 *
	 * @param IAppConfig      $appConfig The app config holding the accent choice.
	 * @param IDBConnection   $db        The connection the probe asks.
	 * @param LoggerInterface $logger    Receives a failed probe.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the administrator wants object search to ignore accents.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function enabled(): bool {
		return (new AccentFoldingSetting(appConfig: $this->appConfig))->enabled();
	}//end enabled()

	/**
	 * Store the administrator's choice.
	 *
	 * @param bool $enabled Whether object search is to ignore accents.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function store(bool $enabled): void {
		(new AccentFoldingSetting(appConfig: $this->appConfig))->store(enabled: $enabled);
	}//end store()

	/**
	 * Why the database cannot fold accents, or '' when it can.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-accent-folding-is-visible-to-administrators-and-can-be-bypassed
	 */
	#[\Override]
	public function unavailableReason(): string {
		$this->probe ??= new MagicUnaccentProbe(db: $this->db, logger: $this->logger);

		try {
			return $this->probe->reason();
		} catch (Throwable $e) {
			return MagicUnaccentProbe::REASON_UNSUPPORTED;
		}
	}//end unavailableReason()
}//end class
