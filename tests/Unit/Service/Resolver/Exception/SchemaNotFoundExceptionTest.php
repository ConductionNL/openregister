<?php

/**
 * Unit test for SchemaNotFoundException.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Resolver\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver\Exception;

use Exception;
use OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\UnresolvedValueException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey::class)]
#[CoversClass(\OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException::class)]
class SchemaNotFoundExceptionTest extends TestCase {

	public function testItNamesTheSchemaTheConfigKeyAndTheApp(): void {
		$previous = new Exception(message: 'no row');

		$error = new SchemaNotFoundException(appId: 'procest', configKey: 'case_schema', resolvedValue: 'zaak', previous: $previous);

		$this->assertSame(
			expected: 'Schema "zaak" (from config key "case_schema" on app "procest") not found in caller tenant.',
			actual: $error->getMessage()
		);
		$this->assertSame(expected: 404, actual: $error->getCode());
		$this->assertSame(expected: 'procest', actual: $error->getAppId());
		$this->assertSame(expected: 'case_schema', actual: $error->getConfigKey());
		$this->assertSame(expected: 'zaak', actual: $error->getResolvedValue());
		$this->assertSame(expected: $previous, actual: $error->getPrevious());
	}
}//end class
