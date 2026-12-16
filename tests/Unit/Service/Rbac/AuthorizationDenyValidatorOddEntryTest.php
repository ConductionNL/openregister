<?php

/**
 * A deny entry that is neither a principal name nor a map names nobody, so it
 * can never be the deny that leaves `manage` without a holder.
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

use OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator;
use OCA\OpenRegister\Kernel\Contracts\DenyResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AuthorizationDenyValidator::class)]
final class AuthorizationDenyValidatorOddEntryTest extends TestCase {

	public function testANumericDenyEntryNamesNobody(): void {
		$denies = $this->createMock(DenyResolverInterface::class);
		$denies->method('denyBlock')->willReturn(['manage' => [42]]);
		$denies->method('entryNames')->willReturnCallback(static fn (mixed $entry, array $principals): ?string => ($principals[0] ?? null));

		$this->assertSame([], (new AuthorizationDenyValidator($denies))->findings(['read' => ['public'], 'deny' => ['manage' => [42]]], "schema 'zaak'"));
	}//end testANumericDenyEntryNamesNobody()
}//end class
