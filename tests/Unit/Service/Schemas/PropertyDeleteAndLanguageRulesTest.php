<?php

/**
 * PropertyDeleteAndLanguageRules: a property's sourceLanguage and onDelete are refused when they cannot hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use Exception;
use OCA\OpenRegister\Service\Schemas\PropertyDeleteAndLanguageRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Object\ReferenceKey::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schemas\PropertyDeleteAndLanguageRules::class)]
final class PropertyDeleteAndLanguageRulesTest extends TestCase {

	/**
	 * The message the rule throws for a property, or null when it passes.
	 *
	 * @param string               $rule     The assertion: sourceLanguage or onDelete
	 * @param array<string, mixed> $property The property
	 *
	 * @return string|null
	 */
	private function refusal(string $rule, array $property): ?string {
		$rules = new PropertyDeleteAndLanguageRules();
		try {
			if ($rule === 'sourceLanguage') {
				$rules->assertSourceLanguage(property: $property, path: 'titel');
			} else {
				$rules->assertOnDelete(property: $property, path: 'zaak');
			}
		} catch (Exception $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	/**
	 * Without sourceLanguage there is nothing to check; valid BCP-47 tags on a translatable property pass.
	 *
	 * @return void
	 */
	public function testValidSourceLanguagePasses(): void {
		$this->assertNull($this->refusal(rule: 'sourceLanguage', property: ['type' => 'string']));
		foreach (['nl', 'nld', 'en-GB', 'zh-Hant-TW', 'sr-Latn'] as $tag) {
			$this->assertNull($this->refusal(rule: 'sourceLanguage', property: ['translatable' => true, 'sourceLanguage' => $tag]), $tag);
		}
	}//end testValidSourceLanguagePasses()

	/**
	 * A sourceLanguage on a property that is not translatable is refused.
	 *
	 * @return void
	 */
	public function testSourceLanguageNeedsTranslatable(): void {
		$expected = "'sourceLanguage' at 'titel' requires translatable: true";

		$this->assertSame($expected, $this->refusal(rule: 'sourceLanguage', property: ['sourceLanguage' => 'nl']));
		$this->assertSame($expected, $this->refusal(rule: 'sourceLanguage', property: ['sourceLanguage' => 'nl', 'translatable' => 'true']));
		$this->assertSame($expected, $this->refusal(rule: 'sourceLanguage', property: ['sourceLanguage' => null, 'translatable' => false]));
	}//end testSourceLanguageNeedsTranslatable()

	/**
	 * An empty or non-string tag, and one that is not BCP-47, are refused.
	 *
	 * @return void
	 */
	public function testMalformedTagsAreRefused(): void {
		foreach (['', 5, null] as $tag) {
			$this->assertSame(
				"'sourceLanguage' at 'titel' must be a non-empty string",
				$this->refusal(rule: 'sourceLanguage', property: ['translatable' => true, 'sourceLanguage' => $tag])
			);
		}

		foreach (['NL', 'dutch', 'n', 'nl_NL', 'nl-', 'en-x', "nl\n"] as $tag) {
			$this->assertSame(
				"'sourceLanguage' at 'titel' is not a valid BCP-47 language tag: '$tag'",
				$this->refusal(rule: 'sourceLanguage', property: ['translatable' => true, 'sourceLanguage' => $tag]),
				var_export($tag, true)
			);
		}
	}//end testMalformedTagsAreRefused()

	/**
	 * Every known onDelete action passes on a relation, in any casing and every relation spelling.
	 *
	 * @return void
	 */
	public function testOnDeleteActionsPassOnRelations(): void {
		$this->assertNull($this->refusal(rule: 'onDelete', property: ['type' => 'string']));
		foreach (['CASCADE', 'restrict', 'Set_Null', 'SET_DEFAULT', 'no_action'] as $action) {
			$this->assertNull($this->refusal(rule: 'onDelete', property: ['$ref' => 'zaak', 'onDelete' => $action]), $action);
		}

		$this->assertNull($this->refusal(rule: 'onDelete', property: ['items' => ['$ref' => 'zaak'], 'onDelete' => 'CASCADE']));
		$this->assertNull($this->refusal(rule: 'onDelete', property: ['referenceSchema' => 'zaak', 'onDelete' => 'CASCADE']));
		$this->assertNull($this->refusal(rule: 'onDelete', property: ['items' => ['referenceSchema' => 'zaak'], 'onDelete' => 'CASCADE']));
	}//end testOnDeleteActionsPassOnRelations()

	/**
	 * onDelete on a property that is no relation is refused.
	 *
	 * @return void
	 */
	public function testOnDeleteNeedsARelation(): void {
		$notRelations = [
			['onDelete' => 'CASCADE'],
			['items' => 'zaak', 'onDelete' => 'CASCADE'],
			['items' => ['type' => 'string'], 'onDelete' => 'CASCADE'],
		];
		foreach ($notRelations as $property) {
			$this->assertSame(
				"'onDelete' at 'zaak' is only valid on relation properties with '\$ref' or 'referenceSchema'",
				$this->refusal(rule: 'onDelete', property: $property)
			);
		}
	}//end testOnDeleteNeedsARelation()

	/**
	 * An unknown action is refused, naming the valid ones.
	 *
	 * @return void
	 */
	public function testUnknownActionIsRefused(): void {
		$this->assertSame(
			"Invalid onDelete value 'delete' at 'zaak'. Must be one of: CASCADE, RESTRICT, SET_NULL, SET_DEFAULT, NO_ACTION",
			$this->refusal(rule: 'onDelete', property: ['$ref' => 'zaak', 'onDelete' => 'delete'])
		);
	}//end testUnknownActionIsRefused()

	/**
	 * A referenceKey other than uuid allows only RESTRICT.
	 *
	 * @return void
	 */
	public function testReferenceKeyNeedsRestrict(): void {
		$expected = "'referenceKey' at 'zaak' is only valid with onDelete RESTRICT";

		$this->assertSame($expected, $this->refusal(rule: 'onDelete', property: ['$ref' => 'zaak', 'referenceKey' => 'code', 'onDelete' => 'CASCADE']));
		$this->assertNull($this->refusal(rule: 'onDelete', property: ['$ref' => 'zaak', 'referenceKey' => 'code', 'onDelete' => 'restrict']));
		$this->assertNull($this->refusal(rule: 'onDelete', property: ['$ref' => 'zaak', 'referenceKey' => 'uuid', 'onDelete' => 'CASCADE']));
	}//end testReferenceKeyNeedsRestrict()
}//end class
