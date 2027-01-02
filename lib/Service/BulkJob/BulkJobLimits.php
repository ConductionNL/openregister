<?php

/**
 * BulkJobLimits: the size limits of bulk jobs, read from the instance settings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use OCP\IAppConfig;
use Override;

/**
 * The ceilings and batch size bulk jobs run under, each the administered value or its default.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
class BulkJobLimits implements BulkJobLimitsInterface {

	/**
	 * The app id every config key is stored under.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * The instance ceiling on the largest selection one job may carry.
	 *
	 * @var string
	 */
	public const CEILING_KEY = 'bulk_job_max_selection';

	/**
	 * The default ceiling when the instance names none.
	 *
	 * @var int
	 */
	public const CEILING_DEFAULT = 1000;

	/**
	 * The instance ceiling on how much undo data one job may store, in bytes.
	 *
	 * @var string
	 */
	public const UNDO_CEILING_KEY = 'bulk_job_max_undo_bytes';

	/**
	 * The default undo ceiling: one mebibyte.
	 *
	 * @var int
	 */
	public const UNDO_CEILING_DEFAULT = 1048576;

	/**
	 * How many members one background batch walks.
	 *
	 * @var string
	 */
	public const BATCH_SIZE_KEY = 'bulk_job_batch_size';

	/**
	 * The default batch size.
	 *
	 * @var int
	 */
	public const BATCH_SIZE_DEFAULT = 25;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Instance settings.
	 */
	public function __construct(private readonly IAppConfig $appConfig) {
	}//end __construct()

	/**
	 * The largest selection one job may carry on this instance.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[Override]
	public function getCeiling(): int {
		return $this->atLeastOne(key: self::CEILING_KEY, default: self::CEILING_DEFAULT);
	}//end getCeiling()

	/**
	 * How many members one background batch walks.
	 *
	 * @return int The batch size.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[Override]
	public function getBatchSize(): int {
		return $this->atLeastOne(key: self::BATCH_SIZE_KEY, default: self::BATCH_SIZE_DEFAULT);
	}//end getBatchSize()

	/**
	 * How much undo data one job may store on this instance, in bytes.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	#[Override]
	public function getUndoCeiling(): int {
		return $this->atLeastOne(key: self::UNDO_CEILING_KEY, default: self::UNDO_CEILING_DEFAULT);
	}//end getUndoCeiling()

	/**
	 * The administered value of a key when it is at least one, else the default.
	 *
	 * @param string $key     The setting.
	 * @param int    $default The value when the setting is missing or below one.
	 *
	 * @return int The limit.
	 */
	private function atLeastOne(string $key, int $default): int {
		$value = $this->appConfig->getValueInt(self::APP_ID, $key, $default);
		if ($value < 1) {
			return $default;
		}

		return $value;
	}//end atLeastOne()
}//end class
