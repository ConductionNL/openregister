<?php

/**
 * What AnonymousEnvelope::redactConfiguration() does with an answer that is no row.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\AnonymousEnvelope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A scalar configuration answer passes through untouched.
 */
#[CoversClass(AnonymousEnvelope::class)]
final class AnonymousEnvelopeTailTest extends TestCase {

	public function testAScalarConfigurationAnswerIsReturnedAsIs(): void {
		$this->assertSame('plain', (new AnonymousEnvelope())->redactConfiguration(data: 'plain'));
		$this->assertNull((new AnonymousEnvelope())->redactConfiguration(data: null));
	}//end testAScalarConfigurationAnswerIsReturnedAsIs()
}//end class
