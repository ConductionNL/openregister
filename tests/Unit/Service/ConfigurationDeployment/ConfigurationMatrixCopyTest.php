<?php

/**
 * Unit tests for the address of a configuration matrix copy.
 *
 * A copy names the key prefix of the matrix, the subject or bundle it copies
 * from and onto, and the layer both live at; without a layer it is the subject layer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationMatrixCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConfigurationMatrixCopy::class)]
final class ConfigurationMatrixCopyTest extends TestCase {

	public function testWithoutALayerTheCopyIsAtTheSubjectLayer(): void {
		$copy = new ConfigurationMatrixCopy(prefix: 'rbac.', fromRef: 'subject-a', toRef: 'subject-b');

		$this->assertSame('subject', $copy->layer);
		$this->assertSame(ConfigurationLayer::SUBJECT, $copy->layer);
	}//end testWithoutALayerTheCopyIsAtTheSubjectLayer()

	public function testANamedLayerIsKept(): void {
		$copy = new ConfigurationMatrixCopy(prefix: 'rbac.', fromRef: 'bundle-a', toRef: 'bundle-b', layer: ConfigurationLayer::BUNDLE);

		$this->assertSame('bundle', $copy->layer);
	}//end testANamedLayerIsKept()

	public function testThePrefixAndBothReferencesAreKeptAsGiven(): void {
		$copy = new ConfigurationMatrixCopy(prefix: 'notifications.', fromRef: 'from-ref', toRef: 'to-ref', layer: ConfigurationLayer::REGISTER);

		$this->assertSame('notifications.', $copy->prefix);
		$this->assertSame('from-ref', $copy->fromRef);
		$this->assertSame('to-ref', $copy->toRef);
		$this->assertSame('register', $copy->layer);
	}//end testThePrefixAndBothReferencesAreKeptAsGiven()
}//end class
