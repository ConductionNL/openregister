<?php

/**
 * OpenRegister webhook action ref
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * The webhook route and the webhook id a failure is about.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final readonly class WebhookActionRef {
	/**
	 * Bundle the route and the webhook.
	 *
	 * @param string $action The route name, a key of the failures table.
	 * @param int    $id     The webhook id.
	 */
	public function __construct(
		public string $action,
		public int $id,
	) {
	}//end __construct()
}//end class
