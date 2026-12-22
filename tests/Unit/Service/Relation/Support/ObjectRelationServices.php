<?php

/**
 * Builds ObjectRelationService the way the container does, from its stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation\Support;

use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectRelationStores;
use OCA\OpenRegister\Service\Relation\RelationLineageRecorder;
use OCA\OpenRegister\Service\Relation\RelationLinkRecorder;
use OCA\OpenRegister\Service\Relation\RelationRowReader;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Test factory for ObjectRelationService and its three collaborators.
 */
final class ObjectRelationServices {
	/**
	 * The service over a reader, a lineage recorder and a link recorder sharing one set of stores.
	 *
	 * @param ObjectRelationStores $stores The relation row mapper, the schema mapper and the vocabulary.
	 * @param LoggerInterface $logger Logger.
	 * @param IUserSession|null $userSession Who is writing the row.
	 *
	 * @return ObjectRelationService The service.
	 */
	public static function make(
		ObjectRelationStores $stores,
		LoggerInterface $logger,
		?IUserSession $userSession = null,
	): ObjectRelationService {
		return new ObjectRelationService(
			reader: new RelationRowReader(stores: $stores, logger: $logger),
			lineage: new RelationLineageRecorder(mapper: $stores->mapper, userSession: $userSession),
			links: new RelationLinkRecorder(mapper: $stores->mapper, userSession: $userSession),
		);
	}//end make()
}//end class
