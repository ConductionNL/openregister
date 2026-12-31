<?php

/**
 * AuthorizationEntryTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Schema\AuthorizationEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An authorization entry says where it sits, for a refusal message.
 */
#[CoversClass(\OCA\OpenRegister\Db\Schema\AuthorizationEntry::class)]
class AuthorizationEntryTest extends TestCase {

	public function testItNamesItsActionAndContext(): void {
		$entry = new AuthorizationEntry(key: 'approve', value: ['roles' => ['manager']], context: "schema 'dossiers'");

		$this->assertSame("action 'approve' in schema 'dossiers'", $entry->where());
		$this->assertSame(['roles' => ['manager']], $entry->value);
	}//end testItNamesItsActionAndContext()

	public function testANumericKeyIsNamedAsIs(): void {
		$this->assertSame("action '0' in register 3", (new AuthorizationEntry(key: 0, value: null, context: 'register 3'))->where());
	}//end testANumericKeyIsNamedAsIs()
}//end class
