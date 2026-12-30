<?php

/**
 * Tests for TransferContext.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Edepot
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Service\Edepot\TransferContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Edepot\TransferContext::class)]
class TransferContextTest extends TestCase {

	public function testTheContextReadsTheListFormat(): void {
		$this->assertSame('zip', TransferContext::formatOf(transferList: []));
		$context = TransferContext::confirmed(
			transferList: ['uuid' => 'u', 'packageFormat' => 'bagit'],
			transportName: 'sftp',
			confirmedAt: '2026-12-07T12:00:00+00:00'
		);

		$this->assertSame('u', $context->transferUuid);
		$this->assertSame('bagit', $context->packageFormat);
		$this->assertSame('sftp', $context->transportName);
		$this->assertSame('2026-12-07T12:00:00+00:00', $context->confirmedAt);
	}
}//end class
