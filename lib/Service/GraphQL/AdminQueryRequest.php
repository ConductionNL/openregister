<?php

/**
 * OpenRegister AdminQueryRequest
 *
 * The console query a run or download audits: the document, its variables and
 * the operation name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\GraphQL;

/**
 * The console query a run or download audits. The variables are carried whole;
 * {@see AdminQueryAudit} keeps only their names.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */
final class AdminQueryRequest {

	/**
	 * Name the query.
	 *
	 * @param string               $query     The GraphQL document.
	 * @param array<string, mixed> $variables The variables.
	 * @param string|null          $operation The operation name.
	 */
	public function __construct(
		public readonly string $query,
		public readonly array $variables=[],
		public readonly ?string $operation=null,
	) {
	}//end __construct()

	/**
	 * The query of a controller's request array.
	 *
	 * @param array{query: string, variables: array<string, mixed>, operation: string|null} $request The query request.
	 *
	 * @return self The query.
	 */
	public static function fromArray(array $request): self {
		return new self(query: $request['query'], variables: $request['variables'], operation: $request['operation']);
	}//end fromArray()
}//end class
