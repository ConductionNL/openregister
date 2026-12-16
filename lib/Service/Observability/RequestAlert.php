<?php

/**
 * One request alert: the notification subject and its parameters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Observability;

/**
 * A crossed threshold as the administrators are told about it.
 */
final class RequestAlert {
	/**
	 * Constructor.
	 *
	 * @param string               $subject    The notification subject (one of the RequestAlertEvaluator::SUBJECT_* constants).
	 * @param array<string, mixed> $parameters Its parameters.
	 */
	public function __construct(
		public readonly string $subject,
		public readonly array $parameters,
	) {
	}//end __construct()
}//end class
