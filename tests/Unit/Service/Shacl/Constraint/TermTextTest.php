<?php

/**
 * Unit tests for TermText.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\TermText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The text a string constraint measures: a literal's value, a resource's URI, nothing for a blank node.
 */
#[CoversClass(TermText::class)]
final class TermTextTest extends TestCase {
	public function testALiteralGivesItsLexicalValue(): void {
		$this->assertSame('hello', (new TermText())->of(Literal::create('hello')));
	}

	public function testATypedLiteralGivesItsValueWithoutTheDatatype(): void {
		$this->assertSame('42', (new TermText())->of(Literal::create('42', null, 'http://www.w3.org/2001/XMLSchema#integer')));
	}

	public function testAnEmptyLiteralGivesAnEmptyString(): void {
		$this->assertSame('', (new TermText())->of(Literal::create('')));
	}

	public function testAResourceGivesItsUri(): void {
		$this->assertSame('https://example.org/thing', (new TermText())->of(new Resource('https://example.org/thing')));
	}

	public function testABlankNodeGivesNothing(): void {
		$this->assertNull((new TermText())->of(new Resource('_:b0')));
	}
}
