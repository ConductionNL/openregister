<?php

/**
 * OpenRegister MagicSearchCore
 *
 * The connection, logger and value converters every magic table search runs on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The connection, logger and value converters every magic table search runs on.
 */
final readonly class MagicSearchCore {
	/**
	 * @param IDBConnection                $db The database connection
	 * @param LoggerInterface              $logger The logger
	 * @param SchemaTypeConverterInterface $schemaTypeConverter Turns schema property types into column types
	 * @param DateTimeNormalizerInterface  $dateTimeNormalizer Normalises date and date-time filter values
	 */
	public function __construct(
		public IDBConnection $db,
		public LoggerInterface $logger,
		public SchemaTypeConverterInterface $schemaTypeConverter,
		public DateTimeNormalizerInterface $dateTimeNormalizer,
	) {
	}//end __construct()
}//end class
