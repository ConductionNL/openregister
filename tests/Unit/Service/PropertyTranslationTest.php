<?php

/**
 * Direct tests of PropertyTranslation: the language pair and the sidecar slot of one translated property.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use OCA\OpenRegister\Service\PropertyTranslation;
use OCA\OpenRegister\Service\Translation\LanguagePair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\ObjectTranslationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Translation\LanguagePair::class)]
#[UsesClass(\OCA\OpenRegister\Db\TranslationSlot::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[CoversClass(\OCA\OpenRegister\Service\PropertyTranslation::class)]
class PropertyTranslationTest extends TestCase {

	/**
	 * A property translation for one object, from Dutch to English.
	 *
	 * @param string|null $uuid     The object's uuid.
	 * @param string      $property The property being translated.
	 *
	 * @return PropertyTranslation
	 */
	private function translation(?string $uuid, string $property): PropertyTranslation {
		$object = new ObjectEntity();
		if ($uuid !== null) {
			$object->setUuid($uuid);
		}

		$object->setObject(['title' => 'Besluit op bezwaar']);

		return new PropertyTranslation(
			request: new ObjectTranslationRequest(object: $object, fromLong: 'nl_NL', toLong: 'en_GB'),
			property: $property,
		);
	}

	/**
	 * The provider is asked to translate from the request's source language to its target language.
	 *
	 * @return void
	 */
	public function testTheLanguagesAreTheRequestsSourceAndTarget(): void {
		$languages = $this->translation(uuid: 'obj-1', property: 'title')->languages();

		$this->assertInstanceOf(expected: LanguagePair::class, actual: $languages);
		$this->assertSame(expected: 'nl_NL', actual: $languages->fromLong);
		$this->assertSame(expected: 'en_GB', actual: $languages->toLong);
	}

	/**
	 * The translation is written to the slot of this object, this property and the target language.
	 *
	 * @return void
	 */
	public function testTheTargetSlotIsTheObjectPropertyAndTargetLanguage(): void {
		$slot = $this->translation(uuid: 'obj-1', property: 'title')->targetSlot();

		$this->assertInstanceOf(expected: TranslationSlot::class, actual: $slot);
		$this->assertSame(expected: 'obj-1', actual: $slot->objectUuid);
		$this->assertSame(expected: 'title', actual: $slot->property);
		$this->assertSame(expected: 'en_GB', actual: $slot->language);
	}

	/**
	 * Two properties of one object get two different slots in the same language.
	 *
	 * @return void
	 */
	public function testEachPropertyHasItsOwnSlot(): void {
		$title = $this->translation(uuid: 'obj-1', property: 'title')->targetSlot();
		$summary = $this->translation(uuid: 'obj-1', property: 'summary')->targetSlot();

		$this->assertSame(expected: 'summary', actual: $summary->property);
		$this->assertNotSame(expected: $title->property, actual: $summary->property);
		$this->assertSame(expected: $title->objectUuid, actual: $summary->objectUuid);
		$this->assertSame(expected: $title->language, actual: $summary->language);
	}

	/**
	 * An object without a uuid yet gets an empty object uuid in its slot, never null.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAUuidGetsAnEmptyObjectUuid(): void {
		$slot = $this->translation(uuid: null, property: 'title')->targetSlot();

		$this->assertSame(expected: '', actual: $slot->objectUuid);
	}
}
