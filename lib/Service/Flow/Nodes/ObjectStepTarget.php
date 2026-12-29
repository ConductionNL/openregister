<?php

/**
 * The object a step that acts on objects addresses for one item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;

/**
 * Reads an item's record and the object uuid it names.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() is the stateless renderer every node uses.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
 */
final class ObjectStepTarget {

	/**
	 * The JSON of an item, or an empty array when it carries none.
	 *
	 * @param mixed $item The item.
	 *
	 * @return array The JSON.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public static function jsonOf(mixed $item): array {
		$json = null;
		if (is_array($item) === true) {
			$json = ($item[FlowItems::JSON] ?? null);
		}

		if (is_array($json) === false) {
			return [];
		}

		return $json;
	}//end jsonOf()

	/**
	 * The uuid of the object an item names: the rendered template, else the item's own uuid.
	 *
	 * An item's own uuid is its `uuid`, or, for an item that is a rendered
	 * object (what an object trigger puts in the run), the `@self.id` of its envelope.
	 *
	 * @param array $json       The item's JSON.
	 * @param mixed $configured The configured uuid template.
	 *
	 * @return string The uuid, or an empty string.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public static function uuidOf(array $json, mixed $configured): string {
		if (is_string($configured) === true && trim($configured) !== '') {
			return self::rendered(template: $configured, json: $json);
		}

		return self::ownId(json: $json);
	}//end uuidOf()

	/**
	 * The item's own uuid, else the id in its `@self` envelope, else the empty string.
	 *
	 * @param array<string, mixed> $json The item.
	 *
	 * @return string The id, trimmed.
	 */
	public static function ownId(array $json): string {
		$own = trim((string)($json['uuid'] ?? ''));
		if ($own !== '') {
			return $own;
		}

		$envelope = ($json['@self'] ?? null);
		if (is_array($envelope) === true && is_scalar($envelope['id'] ?? null) === true) {
			return trim((string)$envelope['id']);
		}

		return '';
	}//end ownId()

	/**
	 * A template rendered against an item, trimmed; an empty string for anything that is no scalar.
	 *
	 * @param mixed $template The template.
	 * @param array $json     The item's JSON.
	 *
	 * @return string The text.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md
	 */
	public static function rendered(mixed $template, array $json): string {
		if (is_string($template) === false) {
			return '';
		}

		$value = FlowValueTemplate::render($template, $json);
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end rendered()
}//end class
