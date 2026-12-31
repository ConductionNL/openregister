<?php

/**
 * The audit-trail chain check over the rows of a set of objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Search\ObjectAuditChainInterface;
use OCA\OpenRegister\Service\AuditHashServiceInterface;

/**
 * Verifies the hash chain from the first to the last audit-trail row of the given objects, and verifies nothing when they have none.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class ObjectAuditChain implements ObjectAuditChainInterface {
	/**
	 * Constructor.
	 *
	 * @param AuditTrailIdRange $range Finds the id range of the objects' audit-trail rows.
	 * @param AuditHashServiceInterface $chain Verifies the hash chain.
	 */
	public function __construct(
		private readonly AuditTrailIdRange $range,
		private readonly AuditHashServiceInterface $chain,
	) {
	}//end __construct()

	/**
	 * The chain check over the objects' audit-trail rows.
	 *
	 * @param list<string> $objectUuids The objects.
	 *
	 * @return array{valid: bool|null, entriesVerified: int, brokenAt: mixed, range: array{from: int, to: int}|null, note?: string}
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	#[\Override]
	public function verify(array $objectUuids): array {
		$range = $this->range->of(objectUuids: $objectUuids);
		if ($range === null) {
			return ['valid' => null, 'entriesVerified' => 0, 'brokenAt' => null, 'range' => null, 'note' => self::NOTHING_VERIFIED];
		}

		$result = $this->chain->verifyChain(from: $range['from'], to: $range['to']);

		return [
			'valid' => ($result['valid'] ?? false) === true,
			'entriesVerified' => (int)($result['entriesVerified'] ?? 0),
			'brokenAt' => $result['brokenAt'] ?? null,
			'range' => $range,
		];
	}//end verify()
}//end class
