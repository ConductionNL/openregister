<?php

/**
 * IdentifierSchemeCarryOver — what keeps a rewritten identifier's previous value findable and its number taken.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCP\IConfig;

/**
 * Carries a rewritten identifier over: its previous value stays findable under this
 * instance's issuer, and the counter stays past its number.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeCarryOver {

	/**
	 * The issuer of a previous value: this instance, by its instance id.
	 */
	public const ISSUER_PREFIX = 'openregister:';


	/**
	 * Constructor.
	 *
	 * @param ForeignIdentifierRegistry $foreignIds Keeps each previous value findable.
	 * @param RunningNumbersInterface   $sequences  Keeps the counter past every rewritten number.
	 * @param IConfig                   $config     The instance id, which names the issuer.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function __construct(
		public readonly ForeignIdentifierRegistry $foreignIds,
		public readonly RunningNumbersInterface $sequences,
		public readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The issuer under which this instance keeps previous values.
	 *
	 * Look an old number up with
	 * `ForeignIdentifierRegistry::resolve(issuer: previousIssuer(), value: ...)`.
	 *
	 * @return string The issuer name.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function previousIssuer(): string {
		$instance = trim($this->config->getSystemValueString('instanceid', ''));
		if ($instance === '') {
			$instance = 'local';
		}

		return self::ISSUER_PREFIX.$instance;
	}//end previousIssuer()
}//end class
