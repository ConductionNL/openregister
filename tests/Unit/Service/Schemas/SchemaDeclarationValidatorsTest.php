<?php

/**
 * The factory the schema save's declaration checks build their validators
 * through: each answers its own validator, fresh on every call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\Relation\RelationAnnotationValidator;
use OCA\OpenRegister\Service\Relation\RelationTypeResolver;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use PHPUnit\Framework\TestCase;

/**
 * SchemaDeclarationValidators.
 *
 * @covers \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @covers \OCA\OpenRegister\Service\Schemas\RelationDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Relation\RelationTypeResolver
 * @uses \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration
 */
class SchemaDeclarationValidatorsTest extends TestCase {

	public function testEachFactoryAnswersItsOwnValidator(): void {
		$this->assertInstanceOf(RelationAnnotationValidator::class, SchemaDeclarationValidators::relations()->relation());
		$this->assertInstanceOf(LinkExposure::class, SchemaDeclarationValidators::relations()->linkExposure());
		$this->assertInstanceOf(RelationTypeResolver::class, SchemaDeclarationValidators::relations()->relationTypes());
		$this->assertInstanceOf(ExternalLinkAnnotationValidator::class, SchemaDeclarationValidators::externalLinks());
		$this->assertInstanceOf(RegistryAnnotationValidator::class, SchemaDeclarationValidators::registry());
		$this->assertInstanceOf(ConsentAnnotationValidator::class, SchemaDeclarationValidators::consent());
		$this->assertInstanceOf(ExtendingFormDeclaration::class, SchemaDeclarationValidators::extendingForm());
		$this->assertInstanceOf(UniqueConstraintEvaluator::class, SchemaDeclarationValidators::uniqueConstraints());
	}//end testEachFactoryAnswersItsOwnValidator()

	public function testEveryCallAnswersAFreshInstance(): void {
		$this->assertNotSame(SchemaDeclarationValidators::relations()->relation(), SchemaDeclarationValidators::relations()->relation());
		$this->assertNotSame(SchemaDeclarationValidators::relations()->linkExposure(), SchemaDeclarationValidators::relations()->linkExposure());
		$this->assertNotSame(SchemaDeclarationValidators::relations()->relationTypes(), SchemaDeclarationValidators::relations()->relationTypes());
		$this->assertNotSame(SchemaDeclarationValidators::externalLinks(), SchemaDeclarationValidators::externalLinks());
		$this->assertNotSame(SchemaDeclarationValidators::registry(), SchemaDeclarationValidators::registry());
		$this->assertNotSame(SchemaDeclarationValidators::consent(), SchemaDeclarationValidators::consent());
		$this->assertNotSame(SchemaDeclarationValidators::extendingForm(), SchemaDeclarationValidators::extendingForm());
		$this->assertNotSame(SchemaDeclarationValidators::uniqueConstraints(), SchemaDeclarationValidators::uniqueConstraints());
	}//end testEveryCallAnswersAFreshInstance()
}//end class
