<?php
/**
 * ToolCallAuditInterface: where a caller outside Core records an MCP tool call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;

/**
 * Records one MCP tool call on the audit trail, also one that was refused and never ran.
 *
 * The trail stores the arguments as a digest only. The audit trail mapper
 * answers it (its Core interface extends this one). A failed write is thrown.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
 */
interface ToolCallAuditInterface {

	/**
	 * Record the call, hash-chained, before returning.
	 *
	 * @param string               $toolId        The full namespaced tool id.
	 * @param string               $paramsDigest  SHA-256 digest of the canonical arguments.
	 * @param array<string, mixed> $resultSummary What happened (for a refusal: isError, why, the argument and constraint).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	public function recordToolCall(string $toolId, string $paramsDigest, array $resultSummary): void;

	/**
	 * Record one tool invocation, hash-chained, naming the register, schema and object it touched.
	 *
	 * @param ToolInvocation $invocation The tool id, the SHA-256 digest of its canonical arguments, the outcome
	 *                                   summary and what it touched.
	 *
	 * @return AuditTrail The persisted, hash-chained entry.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function recordToolInvocation(ToolInvocation $invocation): AuditTrail;
}//end interface
