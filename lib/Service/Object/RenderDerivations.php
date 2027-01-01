<?php

/**
 * OpenRegister render derivations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TemporalValuesInterface;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\UrnService;

/**
 * What a render derives values and links with.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class RenderDerivations {
	/**
	 * Bundle the services.
	 *
	 * @param ComputedFieldHandler               $computedFieldHandler Evaluates computed fields.
	 * @param ExpressionEvaluatorInterface       $calculationEvaluator Evaluates derived properties.
	 * @param LinkedEntityEnricher               $linkedEntityEnricher Enriches linked entity metadata.
	 * @param UrnService                         $urnService           Resolves register, schema and object URNs.
	 * @param TemporalValuesInterface|null       $temporalValues       Today's values of temporal calculations; none skips them.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function __construct(
		public readonly ComputedFieldHandler $computedFieldHandler,
		public readonly ExpressionEvaluatorInterface $calculationEvaluator,
		public readonly LinkedEntityEnricher $linkedEntityEnricher,
		public readonly UrnService $urnService,
		public readonly ?TemporalValuesInterface $temporalValues = null,
	) {
	}//end __construct()
}//end class
