<?php

/**
 * A translation save field carries one property's target, its stored language map and the reader's chain.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\TranslationSaveField;
use OCA\OpenRegister\Service\Object\TranslationSaveTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\TranslationSaveField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationSaveTarget::class)]
class TranslationSaveFieldTest extends TestCase {

	public function testItCarriesTheTargetTheStoredMapAndTheReadChain(): void {
		$target = new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: null, property: 'title');
		$field  = new TranslationSaveField(target: $target, storedMap: ['nl' => 'Ontvangen', 'en' => 'Received'], readChain: ['en', 'nl']);

		$this->assertSame($target, $field->target);
		$this->assertSame('title', $field->target->property);
		$this->assertSame(['nl' => 'Ontvangen', 'en' => 'Received'], $field->storedMap);
		$this->assertSame(['en', 'nl'], $field->readChain);
	}//end testItCarriesTheTargetTheStoredMapAndTheReadChain()

	public function testANewObjectHasNoStoredMapAndNoReadChain(): void {
		$field = new TranslationSaveField(target: new TranslationSaveTarget(defaultLanguage: 'nl', targetLanguage: 'en'));

		$this->assertNull($field->storedMap);
		$this->assertSame([], $field->readChain);
		$this->assertSame('en', $field->target->wrappingLanguage());
	}//end testANewObjectHasNoStoredMapAndNoReadChain()
}//end class
