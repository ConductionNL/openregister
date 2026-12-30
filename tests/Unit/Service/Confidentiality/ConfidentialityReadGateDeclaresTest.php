<?php

/**
 * ConfidentialityReadGateDeclaresTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::declares}
 * on real Schema entities: only a schema whose configuration carries a
 * non-null confidentiality block declares one, an empty block included, and
 * `ruleFor()` answers no rule for every schema that does not.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether a schema declares a confidentiality block.
 */
#[CoversClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Confidentiality\ConfidentialityRule::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ConfidentialityReadGateDeclaresTest extends TestCase {

	/**
	 * A real schema with the given configuration.
	 *
	 * @param array<string, mixed>|null $configuration The configuration.
	 *
	 * @return Schema
	 */
	private static function schema(?array $configuration): Schema {
		$schema = new Schema();
		$schema->setSlug('aanvraag');
		$schema->setProperties(['status' => ['type' => 'string']]);
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}
		return $schema;
	}//end schema()

	/**
	 * Configurations that declare no confidentiality block.
	 *
	 * @return array<string, array{array<string, mixed>|null}>
	 */
	public static function undeclared(): array {
		return [
			'no configuration'    => [null],
			'empty configuration' => [[]],
			'other keys only'     => [['objectNameField' => 'status']],
			'block set to null'   => [[ConfidentialityAnnotationValidator::ANNOTATION => null]],
		];
	}//end undeclared()

	/**
	 * A schema without a non-null block declares none and has no rule.
	 *
	 * @param array<string, mixed>|null $configuration The configuration.
	 *
	 * @return void
	 */
	#[DataProvider('undeclared')]
	public function testUndeclaredSchemaHasNoRule(?array $configuration): void {
		$schema = self::schema($configuration);

		$this->assertFalse(ConfidentialityReadGate::declares($schema));
		$this->assertNull(ConfidentialityReadGate::ruleFor($schema));
	}//end testUndeclaredSchemaHasNoRule()

	/**
	 * Any non-null block declares, an empty one and a malformed one included.
	 *
	 * @return void
	 */
	public function testAnyNonNullBlockDeclares(): void {
		$this->assertTrue(ConfidentialityReadGate::declares(self::schema([ConfidentialityAnnotationValidator::ANNOTATION => []])));
		$this->assertTrue(ConfidentialityReadGate::declares(self::schema([ConfidentialityAnnotationValidator::ANNOTATION => 'geheim'])));
		$this->assertNotNull(ConfidentialityReadGate::ruleFor(self::schema([ConfidentialityAnnotationValidator::ANNOTATION => []])));
	}//end testAnyNonNullBlockDeclares()
}//end class
