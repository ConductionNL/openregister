<?php

/**
 * OpenRegister PolicyContextParam
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller\Support;

use OCP\IRequest;

/**
 * The `policyContext` an extraction or anonymise call passes, read from the request.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
 */
final class PolicyContextParam {

	/**
	 * The request's `policyContext`, as an object or as JSON; empty when absent or unreadable.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	public function from(IRequest $request): array {
		$context = $request->getParam('policyContext', []);
		if (is_string($context) === true) {
			$context = json_decode($context, true);
		}

		if (is_array($context) === false) {
			return [];
		}

		return $context;
	}//end from()
}//end class
