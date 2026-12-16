<?php

/**
 * A register whose schema list holds something other than a schema reference has no knowable schemas.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use OCA\OpenRegister\Service\Federation\ShareTargets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ShareTargets::registerSchemas() over a malformed schema list.
 */
#[CoversClass(ShareTargets::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
class ShareTargetsTailTest extends TestCase {

	/**
	 * A schema entry that is neither an id nor a slug makes the register's schemas unknowable: null, not a partial list.
	 *
	 * @return void
	 */
	public function testAMalformedSchemaEntryMakesTheSchemasUnknown(): void {
		// As a row hydrated from storage can carry it: the setter's normalising is bypassed.
		$register = $this->createMock(Register::class);
		$register->method('getSchemas')->willReturn([['id' => 5]]);

		$resolver = $this->createMock(RegisterScopedSchemaResolverInterface::class);
		$resolver->method('resolveRegister')->with('zaken')->willReturn($register);
		$resolver->expects($this->never())->method('resolveSchemaWithin');

		$share = new FederatedShare();
		$share->setRegister('zaken');

		$targets = new ShareTargets($resolver, $this->createMock(ObjectOperationsInterface::class));

		$this->assertNull($targets->registerSchemas(share: $share));
	}//end testAMalformedSchemaEntryMakesTheSchemasUnknown()
}//end class
