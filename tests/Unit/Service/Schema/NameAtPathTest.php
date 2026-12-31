<?php

/**
 * Unit tests for NameAtPath.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schema\NameAtPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NameAtPath::class)]
final class NameAtPathTest extends TestCase {

	public function testItStartsAtTheDocumentItself(): void {
		$at = new NameAtPath(name: 'omschrijving');

		$this->assertSame('omschrijving', $at->name);
		$this->assertSame('$', $at->path);
	}

	public function testAChildKeepsTheWordAndGoesOneKeyDeeper(): void {
		$at = new NameAtPath(name: 'omschrijving', path: '$.nested');

		$child = $at->child(key: 'list')->child(key: 1);

		$this->assertSame('omschrijving', $child->name);
		$this->assertSame('$.nested.list.1', $child->path);
		$this->assertSame('$.nested', $at->path);
	}

	public function testOnlyAKeyThatIsTheWordItselfNamesIt(): void {
		$at = new NameAtPath(name: 'omschrijving');

		$this->assertTrue($at->isKey(key: 'omschrijving'));
		$this->assertFalse($at->isKey(key: 'omschrijvingen'));
		$this->assertFalse($at->isKey(key: 0));
		$this->assertTrue((new NameAtPath(name: '3'))->isKey(key: 3));
	}
}
