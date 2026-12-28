<?php

/**
 * Pins the extending-form refusal templates, read from the JSON file beside the declaration.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration
 */
final class ExtendingFormRefusalsFileTest extends TestCase {

	public function testTheTemplatesAreTheTableTheyReplaced(): void {
		$templates = (new ReflectionMethod(ExtendingFormDeclaration::class, 'refusals'))->invoke(null);
		$resolved  = json_decode(
			str_replace('{annotation}', ExtendingFormDeclaration::ANNOTATION, json_encode($templates, JSON_UNESCAPED_SLASHES)),
			true
		);

		// The sha256 of json_encode() of the REFUSALS constant this file replaced.
		$this->assertSame('dbd8adf6031450ac37812924d12d6d08b3c5f4af84b27f5438505508b9e8607d', hash('sha256', json_encode($resolved)));
	}//end testTheTemplatesAreTheTableTheyReplaced()

	public function testARefusalNamesTheAnnotationWhereTheTemplateDoes(): void {
		$refusals = (new ExtendingFormDeclaration())->validate('not an object', 'components.schemas.Form');

		$this->assertSame('extends-form-not-an-object', $refusals[0]['code']);
		$this->assertSame(ExtendingFormDeclaration::ANNOTATION, $refusals[0]['key']);
		$this->assertSame("'x-openregister-extends-form' at 'components.schemas.Form' must be an object.", $refusals[0]['message']);
	}//end testARefusalNamesTheAnnotationWhereTheTemplateDoes()
}//end class
