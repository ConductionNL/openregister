<?php

/**
 * An inbound update names the properties it carries.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registry
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registry;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Registry\InboundUpdate;
use OCA\OpenRegister\Service\Registry\RegistryIdentity;
use PHPUnit\Framework\TestCase;

class InboundUpdateTest extends TestCase {

	private function identity(): RegistryIdentity {
		return new RegistryIdentity('kvk', '12345678');
	}

	public function testItNamesTheCarriedPropertiesInOrder(): void {
		$update = new InboundUpdate($this->identity(), ['name' => 'Acme', 'city' => 'Utrecht'], 'evt-1');

		$this->assertSame(['name', 'city'], $update->propertyNames());
	}

	public function testAnUpdateWithoutPropertiesNamesNone(): void {
		$update = new InboundUpdate($this->identity(), [], 'evt-2');

		$this->assertSame([], $update->propertyNames());
	}

	public function testTheSubscriptionStateAndErrorDefaultToNone(): void {
		$update = new InboundUpdate($this->identity(), ['name' => 'Acme'], 'evt-3');

		$this->assertNull($update->subscriptionState);
		$this->assertSame('', $update->error);
		$this->assertSame('evt-3', $update->eventReference);
	}
}
