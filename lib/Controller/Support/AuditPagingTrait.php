<?php

/**
 * OpenRegister audit paging trait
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

/**
 * The paging block both audit lists answer with.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
trait AuditPagingTrait {

	/**
	 * The paging block of a list answer.
	 *
	 * @param int|float            $total  Rows in the whole list.
	 * @param array<string, mixed> $params The request parameters (page, limit, offset).
	 *
	 * @return array<string, mixed> The paging keys.
	 */
	private static function paging(int|float $total, array $params): array {
		return [
			'total' => $total,
			'page' => $params['page'],
			'pages' => ceil($total / $params['limit']),
			'limit' => $params['limit'],
			'offset' => $params['offset'],
		];
	}//end paging()
}//end trait
