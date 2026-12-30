<?php

/**
 * ContextChatCandidate — an object whose schema opted in to Context Chat
 * indexing, together with that schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * An opted-in object and the schema it was resolved against.
 *
 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
 */
final class ContextChatCandidate {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema       $schema The object's (opted-in) schema.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly Schema $schema,
	) {
	}//end __construct()

	/**
	 * A human-readable title for the content item: the object's name, else its summary,
	 * else its uuid.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function title(): string {
		$data = $this->object->getObject();

		$name = ($data['name'] ?? $this->object->getName() ?? null);
		if (is_string($name) === true && $name !== '') {
			return $name;
		}

		$summary = ($data['summary'] ?? $this->object->getSummary() ?? null);
		if (is_string($summary) === true && $summary !== '') {
			return $summary;
		}

		return (string)($this->object->getUuid() ?? 'Untitled object');
	}//end title()

	/**
	 * A flat text rendering of the object's non-writeOnly, non-relation scalar properties,
	 * for the content item's plain-text `content`. Richer per-field control is deferred
	 * (see design.md Open Questions).
	 *
	 * @return string The rendered content.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function content(): string {
		$writeOnly = $this->schema->getWriteOnlyProperties();
		$lines     = [];

		foreach ($this->object->getObject() as $key => $value) {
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
