<?php

/**
 * SequenceScope: the register, schema and scope key a running number is counted in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;


use OCA\OpenRegister\Service\SequenceScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
 */
#[CoversClass(\OCA\OpenRegister\Service\SequenceScope::class)]
class SequenceScopeTest extends TestCase {

	public function testToArrayNamesRegisterSchemaAndScopeKey(): void {
		$scope = new SequenceScope(3, 8, '2026');

		$this->assertSame(['registerId' => 3, 'schemaId' => 8, 'scopeKey' => '2026'], $scope->toArray());
	}

	public function testEmptyScopeKeyIsKept(): void {
		$this->assertSame('', (new SequenceScope(1, 2, ''))->toArray()['scopeKey']);
	}
}
