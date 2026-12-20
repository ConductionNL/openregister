<?php

/**
 * The title and plain-text content of an object's Context Chat item.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Renders what ContextChatSubmissionListener submits: a human-readable title,
 * and a flat text of the object's non-writeOnly scalar properties.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
final class ContextChatItemText {

	/**
	 * A human-readable title for the content item: name, else summary, else uuid.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function title(ObjectEntity $object): string {
		$data = $object->getObject();

		$name = ($data['name'] ?? $object->getName() ?? null);
		if (is_string($name) === true && $name !== '') {
			return $name;
		}

		$summary = ($data['summary'] ?? $object->getSummary() ?? null);
		if (is_string($summary) === true && $summary !== '') {
			return $summary;
		}

		return (string)($object->getUuid() ?? 'Untitled object');
	}//end title()

	/**
	 * Render a flat text representation of an object's non-writeOnly,
	 * non-relation scalar properties, for the content item's plain-text
	 * `content`. Richer per-field control is deferred (see design.md Open
	 * Questions).
	 *
	 * @param ContextChatCandidate $candidate The object and its schema (for the writeOnly property allow-list).
	 *
	 * @return string The rendered content.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function content(ContextChatCandidate $candidate): string {
		$data = $candidate->object->getObject();
		$writeOnly = $candidate->schema->getWriteOnlyProperties();
		$lines = [];

		foreach ($data as $key => $value) {
			if ($key === '@self' || in_array($key, $writeOnly, true) === true) {
				continue;
			}

			if (is_scalar($value) === false) {
				// Skip relations/nested objects/arrays — text rendering
				// covers scalar properties only.
				continue;
			}

			$lines[] = $key . ': ' . (string) $value;
		}

		return implode(PHP_EOL, $lines);
	}//end content()
}//end class
