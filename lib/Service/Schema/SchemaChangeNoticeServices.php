<?php

/**
 * The services SchemaChangeNoticeService reads, checks and sends through.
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

/**
 * Bundles who builds on a schema, who may read it, the schema lookup and the delivery of the notice.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */
final class SchemaChangeNoticeServices {

	/**
	 * Bundle the services.
	 *
	 * @param SchemaNoticeAudience $audience The callers and followers.
	 * @param SchemaNoticeAccess   $access   Whether a recipient exists and may read the schema.
	 * @param SchemaNoticeLookup   $lookup   The schemas, and the registers that hold one.
	 * @param SchemaNoticeDelivery $delivery The changelog, notifications and job queue.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly SchemaNoticeAudience $audience,
		public readonly SchemaNoticeAccess $access,
		public readonly SchemaNoticeLookup $lookup,
		public readonly SchemaNoticeDelivery $delivery,
	) {
	}//end __construct()
}//end class
