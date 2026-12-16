<?php

/**
 * JobRunMapperInterface: what callers outside the Db component use of JobRunMapper.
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
 * The methods of JobRunMapper that callers outside the Db component use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it and each of its role interfaces to JobRunMapper. It is the union of
 * those roles; a caller depends on the role it uses.
 */
interface JobRunMapperInterface extends
	JobRunWriterInterface,
	JobRunCountsInterface,
	JobRunListingInterface {
}//end interface
