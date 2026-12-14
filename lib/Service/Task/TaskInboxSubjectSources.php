<?php

/**
 * Where an inbox row's subject context and delivery state come from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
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

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;

/**
 * Where an inbox row's subject context and delivery state come from, for {@see TaskInboxService}.
 *
 * Every source is nullable so the inbox stays constructible without it: a row's subject
 * context then reads null and its delivery state says it is unknown, which is honest; the
 * TASK list never fails over a context lookup.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
final class TaskInboxSubjectSources {
	/**
	 * Bundle the sources.
	 *
	 * @param ObjectReaderInterface|null    $objects    Resolves subject objects for row context.
	 * @param PortalTaskDeliveryMapper|null $deliveries Reads the delivery state of an EXTERNAL task's ask,
	 *                                                  so the caseworker sees "not yet delivered" instead of
	 *                                                  silence.
	 * @param TaskSubjectLocator|null       $locator    Reads located subjects from their own tables; absent,
	 *                                                  every subject is resolved by the cross-table search.
	 */
	public function __construct(
		public readonly ?ObjectReaderInterface $objects = null,
		public readonly ?PortalTaskDeliveryMapper $deliveries = null,
		public readonly ?TaskSubjectLocator $locator = null,
	) {
	}//end __construct()
}//end class
