<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use PHPUnit\Framework\TestCase;

/**
 * The engine dispatches by registry lookup and knows no app and no node type:
 * capabilities are contributed through RegisterFlowNodesEvent, never special-cased.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-rule-parity/spec.md#requirement-capabilities-are-contributed-not-special-cased
 */
class FlowEngineHasNoAppKnowledgeTest extends TestCase {

	/**
	 * The files that walk a flow and dispatch its steps.
	 */
	private const ENGINE = [
		'FlowEngine.php',
		'FlowStepDispatcher.php',
		'RegistryStepDispatcher.php',
		'FlowNodeRegistry.php',
		'FlowNodeInvoker.php',
		'FlowStreamWalk.php',
	];

	public function testTheEngineNamesNoNodeTypeAndImportsNoNode(): void {
		foreach (self::ENGINE as $file) {
			$code = (string)file_get_contents(__DIR__ . '/../../../../lib/Service/Flow/' . $file);
			$this->assertNotSame('', $code, $file . ' is part of the engine and must exist.');
			$this->assertDoesNotMatchRegularExpression("/['\"][a-z]+\\.[a-z]+(-[a-z]+)*['\"]/", self::withoutComments(code: $code), $file . ' names a node type.');
			$this->assertStringNotContainsString('Service\\Flow\\Nodes\\', $code, $file . ' imports a specific node.');
		}
	}//end testTheEngineNamesNoNodeTypeAndImportsNoNode()

	/**
	 * The code without comments, which may mention apps by way of history.
	 *
	 * @param string $code PHP source.
	 *
	 * @return string
	 */
	private static function withoutComments(string $code): string {
		$out = '';
		foreach (token_get_all($code) as $token) {
			if (is_array($token) === true && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) === true) {
				continue;
			}

			$out .= is_array($token) === true ? $token[1] : $token;
		}

		return $out;
	}//end withoutComments()
}//end class
