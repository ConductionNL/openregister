<?php

/**
 * The keyed pseudonym an erased value is replaced with
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use OCP\IConfig;
use RuntimeException;

/**
 * An erased value becomes `pseudonym:` and the first 16 hex characters of an
 * HMAC-SHA256 keyed with the instance secret (system config `secret`), under a
 * label that keeps the key to this one use. The same value always maps to the
 * same pseudonym on one instance, so pseudonymised entries still line up; the
 * key is never in the audit trail, so a reader of the trail cannot get a BSN,
 * a postcode or a known e-mail address back by hashing every candidate.
 *
 * Rotating the instance secret changes the pseudonyms of later erasures only;
 * entries already rewritten keep theirs.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
class PseudonymKey {
	/**
	 * The label that keeps the instance secret to this one use.
	 */
	private const LABEL = 'openregister/gdpr-pseudonym/v1:';

	/**
	 * Constructor.
	 *
	 * @param IConfig $config Reads the instance secret.
	 */
	public function __construct(
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * The pseudonym of a value: trimmed and lower-cased as the matcher compares it, keyed, cut to 16 hex characters.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the instance has no secret, so no value is replaced by an unkeyed hash.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
	 */
	public function pseudonymOf(string $value): string {
		$secret = $this->config->getSystemValueString('secret', '');
		if ($secret === '') {
			throw new RuntimeException('The instance has no secret, so an erased value cannot be pseudonymised safely.');
		}

		return 'pseudonym:' . substr(hash_hmac('sha256', strtolower(trim($value)), self::LABEL . $secret), 0, 16);
	}//end pseudonymOf()
}//end class
