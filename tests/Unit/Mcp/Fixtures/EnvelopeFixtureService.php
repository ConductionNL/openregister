<?php

/**
 * Test fixture only — `#[McpTool]` methods that answer the way opencatalogi's
 * agent tools do: a created record wrapped under its own key, and a refusal
 * returned as an `error: {code, message}` envelope instead of thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Fixtures
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Fixtures;

use OCA\OpenRegister\Mcp\Attribute\McpTool;

/**
 * EnvelopeFixtureService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Fixtures
 */
class EnvelopeFixtureService {

	/**
	 * Creates a draft and answers with it wrapped under `publication`.
	 *
	 * @param string $title The title.
	 *
	 * @return array<string, mixed> The wrapped draft.
	 */
	#[McpTool]
	public function createDraft(string $title): array {
		return ['publication' => ['id' => 'pub-7', 'title' => $title], 'status' => 'draft'];
	}//end createDraft()

	/**
	 * Refuses with an error envelope.
	 *
	 * @param string $id The target id.
	 *
	 * @return array<string, mixed> The refusal.
	 */
	#[McpTool]
	public function publish(string $id): array {
		return ['error' => ['code' => 'not_permitted', 'message' => 'Not yours: ' . $id]];
	}//end publish()
}//end class
