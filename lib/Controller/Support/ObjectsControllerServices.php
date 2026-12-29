<?php

/**
 * OpenRegister objects controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;

/**
 * Everything the objects controller injects besides the request and the controller session.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class ObjectsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectStore              $store      Object service and mappers.
	 * @param LazyObjectTransfer       $transfer   Export, import, webhooks and upsert, built on first use: a read never
	 *                                             builds the import and export services (and the save path behind them).
	 * @param ObjectGovernanceServices $governance Recovery window, uniqueness, purpose and history.
	 * @param ObjectsExtensions        $extensions Geo and linked data services and the container.
	 * @param DateInputParserInterface $dates Parses the dates a request names.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function __construct(
		public readonly ObjectStore $store,
		public readonly LazyObjectTransfer $transfer,
		public readonly ObjectGovernanceServices $governance,
		public readonly ObjectsExtensions $extensions,
		public readonly DateInputParserInterface $dates,
	) {
	}//end __construct()
}//end class
