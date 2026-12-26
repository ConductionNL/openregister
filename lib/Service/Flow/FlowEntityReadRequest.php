<?php

/**
 * What an entity-read step asks a reader: which entity, and on whose behalf.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * One read of one entity.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
final class FlowEntityReadRequest {

	/**
	 * Constructor.
	 *
	 * @param string $entityType The entity type, like `integriq.source`.
	 * @param string $reference  The entity's reference: a slug, uuid or whatever the owning app resolves.
	 * @param string $actor      The account the run acts as (`runAs`, else who triggered it); empty for a run that acts as nobody.
	 */
	public function __construct(
		public readonly string $entityType,
		public readonly string $reference,
		public readonly string $actor,
	) {
	}//end __construct()

	/**
	 * The read an item asks for: the reference rendered against the item, the actor from the run.
	 *
	 * @param string $entityType The entity type.
	 * @param string $template   The configured reference, possibly a template over the item.
	 * @param array  $json       The item's record.
	 * @param array  $context    The run context (`runAs`, `triggeredBy`).
	 *
	 * @return self|null The request, or null when the reference rendered empty.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate is a stateless helper over its arguments.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public static function forItem(string $entityType, string $template, array $json, array $context): self|null {
		$rendered = FlowValueTemplate::renderTracked(value: $template, json: $json);
		if (is_scalar($rendered['value']) === false || $rendered['unresolved'] !== []) {
			return null;
		}

		$reference = trim((string)$rendered['value']);
		if ($reference === '') {
			return null;
		}

		$actor = trim((string)($context['runAs'] ?? ''));
		if ($actor === '') {
			$actor = trim((string)($context['triggeredBy'] ?? ''));
		}

		return new self(entityType: $entityType, reference: $reference, actor: $actor);
	}//end forItem()
}//end class
