<?php

/**
 * The context a flow message renders against, with the item's object uuid.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Puts a flow item's object uuid in a context as `_uuid`, for `{{ _uuid }}` and `{{ _reference }}`.
 *
 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
 */
final class FlowItemUuidContext {
	/**
	 * The context with the item's object uuid as `_uuid`; a run context's own `_uuid` is dropped.
	 *
	 * The uuid is the item's `uuid`, else its `@self.id`, the same reading the object nodes use.
	 *
	 * @param array $context The context.
	 * @param array $json    The item's json.
	 *
	 * @return array The context.
	 *
	 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
	 */
	public function withUuid(array $context, array $json): array {
		unset($context['_uuid']);
		$uuid = $this->uuidOf(json: $json);
		if ($uuid !== '') {
			$context['_uuid'] = $uuid;
		}

		return $context;
	}//end withUuid()

	/**
	 * The item's object uuid, or an empty string.
	 *
	 * @param array $json The item's json.
	 *
	 * @return string
	 */
	private function uuidOf(array $json): string {
		$own = ($json['uuid'] ?? null);
		if (is_scalar($own) === true && trim((string)$own) !== '') {
			return trim((string)$own);
		}

		$envelope = ($json['@self'] ?? null);
		if (is_array($envelope) === true && is_scalar($envelope['id'] ?? null) === true) {
			return trim((string)$envelope['id']);
		}

		return '';
	}//end uuidOf()
}//end class
