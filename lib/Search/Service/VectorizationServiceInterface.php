<?php

/**
 * VectorizationServiceInterface: the public surface of VectorizationService, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search\Service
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

namespace OCA\OpenRegister\Search\Service;

/**
 * Every public method of VectorizationService. Callers depend on this interface, not on the class.
 *
 * The union of three role interfaces; a caller that needs one role can depend on that role alone.
 */
interface VectorizationServiceInterface extends
	VectorSearchInterface,
	EmbeddingMaintenanceInterface,
	VectorizationRunInterface {
}//end interface
