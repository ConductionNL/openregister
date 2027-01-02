<?php

/**
 * ShippedConflictSettlement: settle an accepted shipped-definition conflict in the baseline store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * Once an admin accepts a shipped part, the schema's baseline moves to that
 * part. Split from ShippedConflictService, which decides whether the part may
 * be accepted, writes it into the live schema and drops the conflict from the
 * pending list.
 *
 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
 */
final class ShippedConflictSettlement
{

	/**
	 * Constructor.
	 *
	 * @param ShippedBaselineStore $baselines Reads and records baselines and pending conflicts.
	 */
	public function __construct(private readonly ShippedBaselineStore $baselines) {
	}//end __construct()

	/**
	 * Move the schema's baseline at the leaf to the shipped definition; nothing when it has no baseline.
	 *
	 * @param string    $slug The schema slug.
	 * @param LeafReset $leaf The accepted path and shipped definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-upgrade-never-silently-discards-a-local-change-req-lca-003
	 */
	public function moveBaseline(string $slug, LeafReset $leaf): void {
		$subject  = $this->baselines->schemaSubject(slug: $slug);
		$baseline = $this->baselines->read(subject: $subject);
		if ($baseline === null) {
			return;
		}

		$definition = (new SchemaPartWriter())->into(tree: $baseline['definition'], leaf: $leaf);
		$this->baselines->record(
			subject: $subject,
			shipped: new ShippedDefinition(definition: (array) $definition, app: $baseline['app'], appVersion: $baseline['appVersion'])
		);
	}//end moveBaseline()
}//end class
