<?php

/**
 * FlowServiceInterface: what callers outside the Service component ask of FlowService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

/**
 * The request-facing, organisation-scoped flow surface, as the flow
 * controllers, the MCP flow tools and the scheduled-flow store use it. Only
 * the methods those callers call, as the union of four roles; a caller may depend on the
 * thinnest role that covers its use.
 */
interface FlowServiceInterface extends
	FlowCatalogueInterface, FlowAuthoringInterface, FlowSharingInterface, FlowExecutionInterface
{
}//end interface
