<?php

/**
 * OpenRegister Schema Import — ProviderCheckRun.
 *
 * What the nightly check knows about one provider during one run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * One provider in one run: its budget, the provider-wide upstream version when its kind has one,
 * and the fresh mappings already read, so a reference shared by several schemas is fetched once.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class ProviderCheckRun {

	/**
	 * The request budget.
	 *
	 * @var ProviderCheckBudget
	 */
	public readonly ProviderCheckBudget $budget;

	/**
	 * The provider-wide upstream version, or null when it was not read.
	 *
	 * @var UpstreamVersion|null
	 */
	public ?UpstreamVersion $upstream = null;

	/**
	 * Fresh mappings by reference: version and properties.
	 *
	 * @var array<string, array{version: string, properties: array<string, mixed>}>
	 */
	public array $fresh = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaProvider $provider  The provider.
	 * @param LastCheck      $lastCheck The run's lastCheck builder.
	 */
	public function __construct(
		public readonly SchemaProvider $provider,
		public readonly LastCheck $lastCheck,
	) {
		$this->budget = new ProviderCheckBudget(limit: (int) ($provider->config['checkBudget'] ?? ProviderCheckBudget::DEFAULT_LIMIT));
	}//end __construct()

}//end class
