<?php

/**
 * OpenRegister WebhookAuthentication
 *
 * The authentication method a webhook trigger's config declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * Reads the authentication method off a webhook trigger's config.
 *
 * A class of static functions and nothing else (split out of
 * TriggerWebhookNode so the webhook controller reaches it without static
 * access to a node with collaborators).
 *
 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class WebhookAuthentication {

	/**
	 * The method a trigger uses when its config declares none.
	 */
	public const DEFAULT = 'signature';

	/**
	 * The method a trigger's config declares: `signature` when it declares none,
	 * otherwise exactly what it says, so an unknown value stays unknown and is
	 * refused rather than read as `none`.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return mixed The declared method.
	 *
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-authenticates-its-caller
	 */
	public static function of(array $config): mixed {
		$method = ($config['authentication'] ?? null);
		if ($method === null || $method === '') {
			return self::DEFAULT;
		}

		return $method;
	}//end of()
}//end class
