<?php

/**
 * Runs one resolved derived-tool call under the invocation audit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

/**
 * Runs a verb of a derived tool and records it in the audit trail, split out of {@see SchemaDerivedToolProvider}.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class DerivedToolInvoker {

	/**
	 * Runs the five coarse-CRUD verbs of a call.
	 *
	 * @var DerivedToolVerbs
	 */
	private readonly DerivedToolVerbs $verbs;

	/**
	 * Records each invocation in the audit trail.
	 *
	 * @var ToolInvocationAudit
	 */
	private readonly ToolInvocationAudit $audit;

	/**
	 * Constructor.
	 *
	 * @param SchemaDerivedToolServices $services The object facade, audit-trail writer and logger.
	 */
	public function __construct(SchemaDerivedToolServices $services) {
		$this->verbs = new DerivedToolVerbs(objectService: $services->objectService);
		$this->audit = new ToolInvocationAudit(
			auditTrailMapper: $services->auditTrailMapper,
			logger: $services->logger,
			source: 'SchemaDerivedToolProvider'
		);
	}//end __construct()

	/**
	 * Runs one verb for a resolved call, audited.
	 *
	 * @param string          $toolId The full tool id; its last segment is the verb (search, get, create, update or delete).
	 * @param DerivedToolCall $call   The target schema, its register and the tool arguments.
	 *
	 * @return array<string, mixed> The verb's result.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function invoke(string $toolId, DerivedToolCall $call): array {
		$verb = substr(string: $toolId, offset: ((int) strrpos($toolId, '.') + 1));

		return $this->audit->run(
			target: new ToolAuditTarget(toolId: $toolId, register: $call->register?->getId(), schema: $call->schema->getId()),
			invocation: new AuditedInvocation(
				arguments: $call->arguments,
				call: fn (): array => $this->verbs->run(verb: $verb, call: $call),
				summarise: fn (array $result): array => $this->verbs->summary(verb: $verb, result: $result)
			)
		);
	}//end invoke()

}//end class
