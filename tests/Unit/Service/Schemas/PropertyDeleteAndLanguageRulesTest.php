<?php

/**
 * Tests for PropertyDeleteAndLanguageRules, the schema checks on sourceLanguage and onDelete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use Exception;
use OCA\OpenRegister\Service\Schemas\PropertyDeleteAndLanguageRules;
use PHPUnit\Framework\TestCase;

/**
 * sourceLanguage needs a translatable property and a BCP-47 tag; onDelete needs a relation, a known action,
 * and RESTRICT when a referenceKey is set.
 */
final class PropertyDeleteAndLanguageRulesTest extends TestCase {

	/**
	 * The message the rule refuses the property with, or null when it is accepted.
	 *
	 * @param string $rule     assertSourceLanguage or assertOnDelete.
	 * @param array  $property The property.
	 *
	 * @return string|null The refusal.
	 */
	private function refusal(string $rule, array $property): ?string {
		try {
			(new PropertyDeleteAndLanguageRules())->$rule($property, 'props.field');
		} catch (Exception $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	/**
	 * A translatable property with a valid tag, or one without sourceLanguage, is accepted.
	 *
	 * @return void
	 */
	public function testValidSourceLanguageIsAccepted(): void {
		foreach (['nl', 'en-GB', 'fry', 'zh-Hant-TW'] as $tag) {
			$property = ['translatable' => true, 'sourceLanguage' => $tag];
			self::assertNull(actual: $this->refusal(rule: 'assertSourceLanguage', property: $property), message: $tag);
		}

		self::assertNull(actual: $this->refusal(rule: 'assertSourceLanguage', property: ['type' => 'string']));
	}//end testValidSourceLanguageIsAccepted()

	/**
	 * sourceLanguage on a property that is not translatable is refused.
	 *
	 * @return void
	 */
	public function testSourceLanguageNeedsTranslatable(): void {
		$message = $this->refusal(rule: 'assertSourceLanguage', property: ['sourceLanguage' => 'nl']);

		self::assertSame(expected: "'sourceLanguage' at 'props.field' requires translatable: true", actual: $message);
	}//end testSourceLanguageNeedsTranslatable()

	/**
	 * An empty, non-string or malformed tag is refused.
	 *
	 * @return void
	 */
	public function testBadLanguageTagsAreRefused(): void {
		foreach (['', 12, 'NL', 'english', 'nl_NL', 'n'] as $tag) {
			$property = ['translatable' => true, 'sourceLanguage' => $tag];
			self::assertNotNull(actual: $this->refusal(rule: 'assertSourceLanguage', property: $property), message: (string)$tag);
		}
	}//end testBadLanguageTagsAreRefused()

	/**
	 * Every known action, in any case, is accepted on a relation, through $ref, referenceSchema or items.
	 *
	 * @return void
	 */
	public function testOnDeleteOnARelationIsAccepted(): void {
		$relations = [['$ref' => '#/s'], ['referenceSchema' => 's'], ['items' => ['$ref' => '#/s']], ['items' => ['referenceSchema' => 's']]];
		foreach ($relations as $relation) {
			foreach (['CASCADE', 'restrict', 'Set_Null', 'SET_DEFAULT', 'NO_ACTION'] as $action) {
				self::assertNull(actual: $this->refusal(rule: 'assertOnDelete', property: $relation + ['onDelete' => $action]), message: $action);
			}
		}

		self::assertNull(actual: $this->refusal(rule: 'assertOnDelete', property: ['type' => 'string']));
	}//end testOnDeleteOnARelationIsAccepted()

	/**
	 * onDelete on a property that is not a relation is refused.
	 *
	 * @return void
	 */
	public function testOnDeleteNeedsARelation(): void {
		$message = $this->refusal(rule: 'assertOnDelete', property: ['type' => 'string', 'onDelete' => 'CASCADE']);

		self::assertStringContainsString(needle: 'only valid on relation properties', haystack: (string)$message);
	}//end testOnDeleteNeedsARelation()

	/**
	 * An unknown action is refused with the list of valid ones.
	 *
	 * @return void
	 */
	public function testUnknownActionIsRefused(): void {
		$message = $this->refusal(rule: 'assertOnDelete', property: ['$ref' => '#/s', 'onDelete' => 'DROP']);

		self::assertSame(
			expected: "Invalid onDelete value 'DROP' at 'props.field'. Must be one of: CASCADE, RESTRICT, SET_NULL, SET_DEFAULT, NO_ACTION",
			actual: $message
		);
	}//end testUnknownActionIsRefused()

	/**
	 * A referenceKey other than uuid is only allowed with RESTRICT.
	 *
	 * @return void
	 */
	public function testReferenceKeyNeedsRestrict(): void {
		$keyed = ['$ref' => '#/s', 'referenceKey' => 'code'];

		self::assertSame(
			expected: "'referenceKey' at 'props.field' is only valid with onDelete RESTRICT",
			actual: $this->refusal(rule: 'assertOnDelete', property: $keyed + ['onDelete' => 'CASCADE'])
		);
		self::assertNull(actual: $this->refusal(rule: 'assertOnDelete', property: $keyed + ['onDelete' => 'restrict']));
		self::assertNull(actual: $this->refusal(rule: 'assertOnDelete', property: ['$ref' => '#/s', 'referenceKey' => 'uuid', 'onDelete' => 'CASCADE']));
	}//end testReferenceKeyNeedsRestrict()
}//end class
