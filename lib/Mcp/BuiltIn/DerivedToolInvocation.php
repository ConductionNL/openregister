<?php

/**
 * One audited call of a schema-derived MCP tool (ADR-063 chain 2/3).
 *
 * Wraps a verb run in exactly one immutable, hash-chained audit record,
 * written for a success and for a failure alike (REQ-DERIVED-006). The verb
 * itself runs in `DerivedToolVerbs`.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;
use Psr\Log\LoggerInterface;

/**
 * DerivedToolInvocation
 *
 * Runs a schema-derived tool's verb inside its audit record.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
 */
class DerivedToolInvocation {

	/**
	 * The source name every audit record of a derived tool carries.
	 *
	 * @var string
	 */
	private const AUDIT_SOURCE = 'SchemaDerivedToolProvider';

	/**
	 * Immutable hash-chained audit-trail writer.
	 *
	 * @var ToolCallAuditInterface
	 */
	private readonly ToolCallAuditInterface $auditTrailMapper;

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Shapes what a call returns and summarises it for the audit record.
	 *
	 * @var DerivedToolResults
	 */
	private readonly DerivedToolResults $results;

	/**
	 * Runs the verb.
	 *
	 * @var DerivedToolVerbs
	 */
	private readonly DerivedToolVerbs $verbs;

	/**
	 * Constructor.
	 *
	 * @param SchemaDerivedToolServices $services The object facade, audit-trail writer and logger.
	 */
	public function __construct(SchemaDerivedToolServices $services) {
		$this->auditTrailMapper = $services->auditTrailMapper;
		$this->logger = $services->logger;
		$this->results = new DerivedToolResults();
		$this->verbs = new DerivedToolVerbs(
			objectService: $services->objectService,
			arguments: new DerivedToolArguments(),
			results: $this->results
		);
	}//end __construct()

	/**
	 * Run one verb and write its audit record, then return the result or rethrow.
	 *
	 * @param string          $toolId Namespaced tool id, e.g. "pipelinq.lead.search".
	 * @param string          $verb   The verb.
	 * @param DerivedToolCall $call   The target schema, its register and the tool arguments.
	 *
	 * @return array<string, mixed> The verb's result.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-006 — Every invocation is audited)
	 */
	public function run(string $toolId, string $verb, DerivedToolCall $call): array {
		$audit = new ToolInvocationAudit(auditTrailMapper: $this->auditTrailMapper, logger: $this->logger, source: self::AUDIT_SOURCE);

		return $audit->run(
			target: new ToolAuditTarget(toolId: $toolId, register: $call->register?->getId(), schema: $call->schema->getId()),
			invocation: new AuditedInvocation(
				arguments: $call->arguments,
				call: fn (): array => $this->verbs->run(verb: $verb, call: $call),
				summarise: fn (array $result): array => $this->results->summary(verb: $verb, result: $result)
			)
		);
	}//end run()

}//end class
