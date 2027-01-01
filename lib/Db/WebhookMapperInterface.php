<?php

/**
 * WebhookMapperInterface: what other components ask of WebhookMapper.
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

use OCA\OpenRegister\Db\Webhook\WebhookFinderInterface;
use OCA\OpenRegister\Db\Webhook\WebhookOwnershipInterface;
use OCA\OpenRegister\Db\Webhook\WebhookWritesInterface;

/**
 * Every public method of WebhookMapper, as the union of its three roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use, not on the class.
 */
interface WebhookMapperInterface extends
	WebhookFinderInterface, WebhookWritesInterface, WebhookOwnershipInterface
{
}//end interface
