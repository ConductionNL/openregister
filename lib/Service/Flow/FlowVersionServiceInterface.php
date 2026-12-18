<?php

/**
 * FlowVersionServiceInterface: what callers outside the Service component ask of FlowVersionService.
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
 * Flow definition versioning, as the flow controller, the scheduled-flow
 * store and the schema flow-import listener use it. Only the methods those callers call.
 *
 * It is the union of FlowVersionReaderInterface (list and read the published versions of a flow) and
 * FlowVersionPublisherInterface (publish, draft, deprecate and preview a flow's versions).
 */
interface FlowVersionServiceInterface extends FlowVersionReaderInterface, FlowVersionPublisherInterface {
}//end interface
