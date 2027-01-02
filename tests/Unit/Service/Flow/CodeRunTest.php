<?php

/**
 * CodeRun: the request a code step sends to the sidecar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunLimits;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\CodeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\CodeRunLimits::class)]
class CodeRunTest extends TestCase {

	public function testTheRequestCarriesSourceModeItemsAndLimits(): void {
		$run = new CodeRun(
			'return items.map(i => i.id);',
			'each',
			[['id' => 1], ['id' => 2]],
			new CodeRunLimits(2000, 64, ['api.example.org'])
		);

		$this->assertSame(
			[
				'source' => 'return items.map(i => i.id);',
				'mode'   => 'each',
				'items'  => [['id' => 1], ['id' => 2]],
				'limits' => ['timeoutMs' => 2000, 'memoryMb' => 64, 'egress' => ['api.example.org']],
			],
			$run->toRequest()
		);
	}

	public function testNoItemsAndNoEgressStayEmpty(): void {
		$request = (new CodeRun('1', 'once', [], new CodeRunLimits(500, 32)))->toRequest();

		$this->assertSame([], $request['items']);
		$this->assertSame([], $request['limits']['egress']);
	}
}
