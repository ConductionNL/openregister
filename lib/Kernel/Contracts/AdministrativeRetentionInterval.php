<?php

/**
 * OpenRegister AdministrativeRetentionInterval
 *
 * The interval an administrative audit retention names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/specs/history-schema-and-settings-edits-audited/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use DateInterval;
use InvalidArgumentException;
use Throwable;

/**
 * The interval an administrative audit retention names.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * audit retention service and the settings save (listed in phpmd.xml
 * StaticAccess). Split out of AdministrativeRetentionPeriod, which holds the
 * stored setting and whose interval() delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/specs/history-schema-and-settings-edits-audited/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class AdministrativeRetentionInterval {

	/**
	 * The interval an ISO 8601 duration names.
	 *
	 * @param string $period The duration.
	 *
	 * @return DateInterval
	 *
	 * @throws InvalidArgumentException When it is empty or cannot be parsed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/specs/history-schema-and-settings-edits-audited/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function of(string $period): DateInterval {
		if (preg_match('/^P(?!$)(\d+Y)?(\d+M)?(\d+W)?(\d+D)?(T(?=\d)(\d+H)?(\d+M)?(\d+S)?)?$/', $period) !== 1) {
			throw new InvalidArgumentException('The administrative audit retention must be an ISO 8601 duration such as P10Y, got "' . $period . '".');
		}

		try {
			return new DateInterval($period);
		} catch (Throwable $e) {
			throw new InvalidArgumentException('The administrative audit retention must be an ISO 8601 duration such as P10Y, got "' . $period . '".', 0, $e);
		}
	}//end of()
}//end class
