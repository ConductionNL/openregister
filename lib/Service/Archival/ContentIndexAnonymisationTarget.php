<?php

/**
 * The content search index of one record, as a store an anonymisation reaches.
 *
 * Text extraction keeps the record's text as chunks (source_type 'object'),
 * and keyword search over content reads those chunks. The chunks were cut from
 * the record before it was anonymised, so they still carry the name. They are
 * dropped; the next extraction cuts them again from the anonymised record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;

/**
 * Drops the content-search chunks of one record.
 *
 * The chunks are reached by the plan's record uuid: an object's numeric id repeats across register/schema tables,
 * so dropping by id could reach another record's chunks.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */
final class ContentIndexAnonymisationTarget implements AnonymisationTarget {

	/**
	 * Constructor.
	 *
	 * @param ChunkMapperInterface $chunks The chunk store.
	 */
	public function __construct(
		private readonly ChunkMapperInterface $chunks,
	) {
	}//end __construct()

	/**
	 * What this target is.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
	 */
	#[\Override]
	public function name(): string {
		return 'the content search index';
	}//end name()

	/**
	 * Reach the record's chunks without writing.
	 *
	 * @param AnonymisationPlan $plan The plan, naming the record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	#[\Override]
	public function prepare(AnonymisationPlan $plan): void {
		$this->chunks->findByObjectUuid(objectUuid: $plan->objectUuid);
	}//end prepare()

	/**
	 * Drop the record's chunks.
	 *
	 * @param AnonymisationPlan $plan The plan, naming the record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
	 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
	 */
	#[\Override]
	public function apply(AnonymisationPlan $plan): void {
		$this->chunks->deleteByObjectUuid(objectUuid: $plan->objectUuid);
	}//end apply()
}//end class
