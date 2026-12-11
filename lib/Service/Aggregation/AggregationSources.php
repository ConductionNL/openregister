<?php

/**
 * OpenRegister AggregationSources
 *
 * Where the aggregation runner reads figures from: the schema catalogue, native SQL and external DBAL registers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider;
use OCP\IAppConfig;
use OCP\IDBConnection;

/**
 * Where the aggregation runner reads figures from: the schema catalogue, native SQL and external DBAL registers.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
final readonly class AggregationSources {

	/**
	 * The app config key of the PHP fallback row cap.
	 */
	public const FALLBACK_ROW_CAP_KEY = 'aggregationFallbackRowCap';

	/**
	 * The PHP fallback row cap when the key is not set.
	 */
	public const FALLBACK_ROW_CAP_DEFAULT = 10000;

	/**
	 * Bundle the collaborators.
	 *
	 * @param SchemaCatalogInterface        $catalog            The register and schema loaders and the magic-table mapper.
	 * @param IDBConnection                 $db                 Database connection for the Postgres-native fast path.
	 * @param DbalObjectSourceProvider|null $dbalSourceProvider Aggregates an external DBAL register; null disables that path.
	 * @param IAppConfig|null               $appConfig          Reads the administered fallback row cap; null keeps the default.
	 */
	public function __construct(
		public SchemaCatalogInterface $catalog,
		public IDBConnection $db,
		public ?DbalObjectSourceProvider $dbalSourceProvider = null,
		public ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The most rows one PHP fallback read hydrates (`aggregationFallbackRowCap`, default 10 000, at least 1).
	 *
	 * The native SQL paths are not capped. The cap bounds the memory one request can
	 * force by varying a filter past the aggregation cache; a capped read marks its
	 * answer `truncated`.
	 *
	 * @return int The cap.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-the-php-fallback-row-cap-is-an-administered-setting
	 */
	public function fallbackRowCap(): int {
		if ($this->appConfig === null) {
			return self::FALLBACK_ROW_CAP_DEFAULT;
		}

		return max(1, $this->appConfig->getValueInt('openregister', self::FALLBACK_ROW_CAP_KEY, self::FALLBACK_ROW_CAP_DEFAULT));
	}//end fallbackRowCap()
}//end class
