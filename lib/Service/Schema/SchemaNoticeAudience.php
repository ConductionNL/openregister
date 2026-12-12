<?php

/**
 * Who builds on a schema: its recorded callers and its followers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaFollowerMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallersInterface;

/**
 * Bundles the caller record and the follower store a breaking-change notice reaches.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */
final class SchemaNoticeAudience {

	/**
	 * Bundle the services.
	 *
	 * @param RouteCallersInterface $callers   The caller record, and whether it is on.
	 * @param SchemaFollowerMapper  $followers The followers.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly RouteCallersInterface $callers,
		public readonly SchemaFollowerMapper $followers,
	) {
	}//end __construct()
}//end class
