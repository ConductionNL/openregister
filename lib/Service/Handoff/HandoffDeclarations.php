<?php

/**
 * HandoffDeclarations — the `x-openregister-handoff` entries a schema declares.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\Schema;

/**
 * Reads the declared handoff entries of a schema, all of them or one by id.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
final class HandoffDeclarations {
	/**
	 * All `x-openregister-handoff` entries declared on a schema.
	 *
	 * @param Schema $schema The source schema.
	 *
	 * @return array<int, array<string, mixed>> The declared entries (empty when none).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: `x-openregister-handoff` declarative dialect)
	 */
	public function all(Schema $schema): array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-handoff'] ?? null);
		if (is_array($annotation) === false) {
			return [];
		}

		$entries = [];
		foreach ($annotation as $entry) {
			if (is_array($entry) === true && is_string($entry['id'] ?? null) === true) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end all()

	/**
	 * One declared handoff entry by id, or null.
	 *
	 * @param Schema $schema    The source schema.
	 * @param string $handoffId The entry id.
	 *
	 * @return array<string, mixed>|null The entry, or null when not declared.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Execute endpoint on an object whose schema declares no handoffs)
	 */
	public function byId(Schema $schema, string $handoffId): ?array {
		foreach ($this->all(schema: $schema) as $entry) {
			if (($entry['id'] ?? null) === $handoffId) {
				return $entry;
			}
		}

		return null;
	}//end byId()
}//end class
