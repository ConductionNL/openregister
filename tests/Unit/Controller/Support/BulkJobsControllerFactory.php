<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\BulkJobsController;

/**
 * Builds BulkJobsController from its services as separate arguments, wrapped into its constructor bundles.
 */
final class BulkJobsControllerFactory {
	/**
	 * The constructor arguments of BulkJobsController.
	 *
	 * @param string $appName Ignored: the controller uses Application::APP_ID.
	 * @param IRequest $request Constructor argument.
	 * @param BulkJobService $service Constructor argument.
	 * @param BulkJobReversal $reversal Constructor argument.
	 * @param BulkJobMapper $jobMapper Constructor argument.
	 * @param BulkActionRegistry $registry Constructor argument.
	 * @param IUserSession $userSession Constructor argument.
	 * @param IGroupManager $groupManager Constructor argument.
	 *
	 * @return array<int, mixed>
	 */
	public static function args(
		string $appName,
		\OCP\IRequest $request,
		\OCA\OpenRegister\Service\BulkJob\BulkJobService $service,
		\OCA\OpenRegister\Service\BulkJob\BulkJobReversal $reversal,
		\OCA\OpenRegister\Db\BulkJobMapper $jobMapper,
		\OCA\OpenRegister\Service\BulkActionRegistry $registry,
		\OCP\IUserSession $userSession,
		\OCP\IGroupManager $groupManager,
		?\OCA\OpenRegister\Service\BulkJob\BulkJobLimitsInterface $limits = null,
	): array {
		return [
			$request,
			new \OCA\OpenRegister\Controller\Support\BulkJobsControllerServices(
				domain: new \OCA\OpenRegister\Controller\Support\BulkJobsDomain(
					jobMapper: $jobMapper,
					service: $service,
					reversal: $reversal,
					registry: $registry,
					limits: ($limits ?? self::defaultLimits()),
				),
				platform: new \OCA\OpenRegister\Controller\Support\BulkJobsPlatform(
					userSession: $userSession,
					groupManager: $groupManager,
				),
			),
		];
	}

	/**
	 * Build BulkJobsController; takes the same arguments as args().
	 *
	 * @param mixed ...$args Arguments for args(), positional or named.
	 *
	 * @return BulkJobsController
	 */
	public static function create(mixed ...$args): BulkJobsController {
		return new BulkJobsController(...self::args(...$args));
	}

	/**
	 * Limits that answer the defaults, for a controller test that does not look at them.
	 *
	 * @return \OCA\OpenRegister\Service\BulkJob\BulkJobLimitsInterface
	 */
	private static function defaultLimits(): \OCA\OpenRegister\Service\BulkJob\BulkJobLimitsInterface {
		return new class implements \OCA\OpenRegister\Service\BulkJob\BulkJobLimitsInterface {
			public function getCeiling(): int {
				return 1000;
			}

			public function getBatchSize(): int {
				return 25;
			}

			public function getUndoCeiling(): int {
				return 1048576;
			}
		};
	}
}
