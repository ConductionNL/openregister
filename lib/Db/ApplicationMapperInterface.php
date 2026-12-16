<?php

/**
 * ApplicationMapperInterface: what callers outside the Db component use of ApplicationMapper.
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

use OCA\OpenRegister\Db\Application\ApplicationLookupInterface;
use OCA\OpenRegister\Db\Application\ApplicationWritesInterface;
use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ApplicationRecordsInterface;

/**
 * The methods of ApplicationMapper that callers outside the Db component use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to ApplicationMapper.
 *
 * The native return types name the Kernel application contract, so a caller
 * below Configuration reads an application without naming the Configuration
 * entity. The template carries the entity class for callers that need it:
 * ApplicationMapper implements `ApplicationMapperInterface<Application>`, and a
 * Configuration caller types its property the same way.
 *
 * The listing, lookup and write methods the MCP application tool uses come
 * from ApplicationRecordsInterface, the Integrations contract this extends; its own
 * find/list and write methods come from the two roles under Db/Application.
 *
 * @template-covariant TApplication of ApplicationInterface
 *
 * @extends ApplicationRecordsInterface<TApplication>
 * @extends ApplicationLookupInterface<TApplication>
 * @extends ApplicationWritesInterface<TApplication>
 */
interface ApplicationMapperInterface extends
	ApplicationRecordsInterface, ApplicationLookupInterface, ApplicationWritesInterface
{
}//end interface
