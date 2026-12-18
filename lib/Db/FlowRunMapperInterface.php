<?php

/**
 * FlowRunMapperInterface: the public surface of FlowRunMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Every public method of FlowRunMapper. Callers depend on this interface, not on the class.
 */
interface FlowRunMapperInterface extends
	FlowRunWorkQueueInterface, FlowRunRetentionInterface, FlowRunActivityInterface,
	FlowRunProgressWindowInterface, FlowRunActiveRunsInterface, FlowRunSubjectHistoryInterface,
	FlowRunLookupInterface, FlowRunWriterInterface, FlowRunListingInterface
{
}//end interface
