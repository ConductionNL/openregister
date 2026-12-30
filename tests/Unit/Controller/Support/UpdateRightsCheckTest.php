<?php

/**
 * UpdateRightsCheck carries who asks, and the schema the relation names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\AuthDenialWarning;
use OCA\OpenRegister\Controller\Support\UpdateRightsCheck;
use PHPUnit\Framework\TestCase;

/**
 * The check is immutable: inSchema() returns a new one.
 */
final class UpdateRightsCheckTest extends TestCase {

	public function testWithoutASchemaTheObjectsOwnApplies(): void {
		$check = new UpdateRightsCheck(userId: 'alice', subjectId: 5);

		$this->assertSame('alice', $check->userId);
		$this->assertSame(5, $check->subjectId);
		$this->assertNull($check->schemaId());
	}

	public function testInSchemaNamesTheSchemaAndLeavesTheOriginal(): void {
		$check   = new UpdateRightsCheck(userId: 'alice', subjectId: 5);
		$inSixth = $check->inSchema(schemaId: '6');

		$this->assertSame('6', $inSixth->schemaId());
		$this->assertSame('alice', $inSixth->userId);
		$this->assertSame(5, $inSixth->subjectId);
		$this->assertNull($check->schemaId());
	}

	public function testWithDenialKeepsTheSchemaAndLeavesTheOriginal(): void {
		$denial = new AuthDenialWarning(message: 'no schema', context: []);
		$check  = (new UpdateRightsCheck(userId: 'alice', subjectId: 5))->inSchema(schemaId: '6');
		$denied = $check->withDenial(denial: $denial);

		$this->assertSame($denial, $denied->denial());
		$this->assertSame('6', $denied->schemaId());
		$this->assertNull($check->denial());
	}
}
