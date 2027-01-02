<?php

/**
 * One object's audit trail to take a subject's values out of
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

/**
 * The object, live or deleted, and the subject's values with the acting user.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
final class TrailErasure {
	/**
	 * Constructor.
	 *
	 * @param string       $objectUuid The object, live or deleted.
	 * @param ErasedValues $subject    The subject's values and who carries out the erasure.
	 */
	public function __construct(
		public readonly string $objectUuid,
		public readonly ErasedValues $subject,
	) {
	}//end __construct()
}//end class
