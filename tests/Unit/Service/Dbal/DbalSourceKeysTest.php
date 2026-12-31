<?php

/**
 * Unit tests for DbalSourceKeys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dbal;

use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;
use OCA\OpenRegister\Service\Dbal\DbalSourceKeys;
use PHPUnit\Framework\TestCase;

/**
 * The provider id and the composite-id separator keep their stored values, and the
 * introspection service still exposes the same values under its old names.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
class DbalSourceKeysTest extends TestCase {

	/**
	 * Stored schemas and object ids carry these exact strings, so they must not change.
	 *
	 * @return void
	 */
	public function testTheKeysKeepTheirStoredValues(): void {
		self::assertSame('dbal-source', DbalSourceKeys::PROVIDER_ID);
		self::assertSame('::', DbalSourceKeys::COMPOSITE_ID_SEPARATOR);
	}//end testTheKeysKeepTheirStoredValues()

	/**
	 * Callers that still read the keys from the introspection service get the same values.
	 *
	 * @return void
	 */
	public function testTheServiceExposesTheSameKeys(): void {
		self::assertSame(DbalSourceKeys::PROVIDER_ID, DatabaseIntrospectionService::PROVIDER_ID);
		self::assertSame(DbalSourceKeys::COMPOSITE_ID_SEPARATOR, DatabaseIntrospectionService::COMPOSITE_ID_SEPARATOR);
	}//end testTheServiceExposesTheSameKeys()
}//end class
