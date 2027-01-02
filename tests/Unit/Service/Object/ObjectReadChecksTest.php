<?php

/**
 * Unit tests for ObjectReadChecks and how ObjectFindRequest exposes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use OCA\OpenRegister\Service\Object\ObjectReadChecks;
use PHPUnit\Framework\TestCase;

/**
 * A find request's read flags come from its checks, unchanged.
 */
final class ObjectReadChecksTest extends TestCase {

	public function testTheRegisterWideRetryIsOnByDefault(): void {
		$checks = new ObjectReadChecks(rbac: true, multitenancy: false, audit: true);

		self::assertTrue($checks->rbac);
		self::assertFalse($checks->multitenancy);
		self::assertTrue($checks->audit);
		self::assertTrue($checks->retryWithoutSchema);
	}//end testTheRegisterWideRetryIsOnByDefault()

	public function testTheRequestExposesItsChecksAsItsOwnFlags(): void {
		$request = new ObjectFindRequest(
			id: 'abc',
			extend: ['owner'],
			files: true,
			checks: new ObjectReadChecks(rbac: false, multitenancy: true, audit: false, retryWithoutSchema: false),
		);

		self::assertSame('abc', $request->id);
		self::assertSame(['owner'], $request->extend);
		self::assertTrue($request->files);
		self::assertFalse($request->rbac);
		self::assertTrue($request->multitenancy);
		self::assertFalse($request->audit);
		self::assertFalse($request->retryWithoutSchema);
	}//end testTheRequestExposesItsChecksAsItsOwnFlags()
}//end class
