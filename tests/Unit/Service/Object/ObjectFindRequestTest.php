<?php

/**
 * ObjectFindRequest::withAccess() changes only the two access checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectFindRequest;
use PHPUnit\Framework\TestCase;

/**
 * withAccess() returns a new request with the given rbac and multitenancy and keeps the rest.
 */
final class ObjectFindRequestTest extends TestCase
{
    /**
     * The access flags change; id, extend, files and audit stay; the original is untouched.
     *
     * @return void
     */
    public function testWithAccessReplacesOnlyTheAccessChecks(): void
    {
        $request = new ObjectFindRequest(id: 'abc', extend: ['owner'], files: true, rbac: true, multitenancy: true, audit: false);

        $changed = $request->withAccess(rbac: false, multitenancy: false);

        $this->assertNotSame($request, $changed);
        $this->assertSame('abc', $changed->id);
        $this->assertSame(['owner'], $changed->extend);
        $this->assertTrue($changed->files);
        $this->assertFalse($changed->audit);
        $this->assertFalse($changed->rbac);
        $this->assertFalse($changed->multitenancy);
        $this->assertTrue($request->rbac);
        $this->assertTrue($request->multitenancy);
    }//end testWithAccessReplacesOnlyTheAccessChecks()

    /**
     * Each flag is set on its own.
     *
     * @return void
     */
    public function testWithAccessSetsEachFlagSeparately(): void
    {
        $request = new ObjectFindRequest(id: 7, extend: null, files: false, rbac: false, multitenancy: false, audit: true);

        $changed = $request->withAccess(rbac: true, multitenancy: false);

        $this->assertSame(7, $changed->id);
        $this->assertNull($changed->extend);
        $this->assertTrue($changed->audit);
        $this->assertTrue($changed->rbac);
        $this->assertFalse($changed->multitenancy);
    }//end testWithAccessSetsEachFlagSeparately()
}//end class
