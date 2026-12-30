<?php

/**
 * SchemaLinkAndConsentValidators: the consent, external-link and registry validators, behind their interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Consent\ConsentAnnotationValidator;
use OCA\OpenRegister\Service\ExternalLink\ExternalLinkAnnotationValidator;
use OCA\OpenRegister\Service\Registry\RegistryAnnotationValidator;
use OCA\OpenRegister\Service\Schemas\SchemaLinkAndConsentValidators;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * SchemaLinkAndConsentValidators.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\SchemaLinkAndConsentValidators::class)]
class SchemaLinkAndConsentValidatorsTest extends TestCase {

	public function testEachFactoryAnswersItsOwnValidator(): void {
		$this->assertInstanceOf(ExternalLinkAnnotationValidator::class, SchemaLinkAndConsentValidators::externalLinks());
		$this->assertInstanceOf(RegistryAnnotationValidator::class, SchemaLinkAndConsentValidators::registry());
		$this->assertInstanceOf(ConsentAnnotationValidator::class, SchemaLinkAndConsentValidators::consent());
	}//end testEachFactoryAnswersItsOwnValidator()

	public function testEveryCallAnswersAFreshInstance(): void {
		$this->assertNotSame(SchemaLinkAndConsentValidators::externalLinks(), SchemaLinkAndConsentValidators::externalLinks());
		$this->assertNotSame(SchemaLinkAndConsentValidators::registry(), SchemaLinkAndConsentValidators::registry());
		$this->assertNotSame(SchemaLinkAndConsentValidators::consent(), SchemaLinkAndConsentValidators::consent());
	}//end testEveryCallAnswersAFreshInstance()
}//end class
