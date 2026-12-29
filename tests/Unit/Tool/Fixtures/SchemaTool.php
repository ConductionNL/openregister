<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Tool\Fixtures;

use OCA\OpenRegister\Mcp\Tool\AbstractTool;

/**
 * A tool another app could ship, with the same short name as a built-in tool.
 */
class SchemaTool extends AbstractTool {
	protected const FUNCTIONS = [
		['describe_thing', 'thing', 'get', 'Describe a thing', [], []],
	];

	/**
	 * No collaborators needed to list the functions.
	 */
	public function __construct() {
	}

	/**
	 * @return string
	 */
	public function getName(): string {
		return 'Outside schema tool';
	}

	/**
	 * @return string
	 */
	public function getDescription(): string {
		return 'A tool named like a built-in one.';
	}

	/**
	 * @param string               $functionName The function.
	 * @param array<string, mixed> $parameters   Its parameters.
	 * @param string|null          $userId       The caller.
	 *
	 * @return array<string, mixed>
	 */
	public function executeFunction(string $functionName, array $parameters, ?string $userId=null): array {
		return [];
	}
}
