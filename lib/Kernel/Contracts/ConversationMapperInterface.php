<?php

/**
 * ConversationMapperInterface: the public surface of ConversationMapper, for callers to type against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Db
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

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Conversation\ConversationAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Conversation\ConversationListingInterface;
use OCA\OpenRegister\Kernel\Contracts\Conversation\ConversationLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Conversation\ConversationTrashInterface;
use OCA\OpenRegister\Kernel\Contracts\Conversation\ConversationWritesInterface;

/**
 * Every public method of ConversationMapper, as its roles. Callers depend on this interface or on the
 * role they use, not on the class.
 */
interface ConversationMapperInterface extends ConversationWritesInterface, ConversationLookupInterface, ConversationListingInterface,
	ConversationTrashInterface, ConversationAccessInterface {
}//end interface
