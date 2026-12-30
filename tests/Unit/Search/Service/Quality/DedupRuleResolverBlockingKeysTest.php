<?php

/**
 * Unit tests for the blocking keys DedupRuleResolver reads off a schema's dedup annotation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/duplicate-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Quality;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\DedupRuleResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\DedupConfig::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
class DedupRuleResolverBlockingKeysTest extends TestCase {

	private function resolved(mixed $blockingKeys): DedupRun {
		$schema = new Schema();
		$schema->setConfiguration(
			['x-openregister-dedup' => ['matchRules' => [['field' => 'title', 'method' => 'exact']], 'blockingKeys' => $blockingKeys]]
		);
		$resolver = $this->createMock(SchemaLookupInterface::class);
		$resolver->method('resolvePair')->willReturn(['register' => new Register(), 'schema' => $schema]);

		$run = (new DedupRuleResolver($resolver))->resolve(new DedupRun('woo', 'besluit'));
		$this->assertNotNull($run);

		return $run;
	}

	public function testOnlyNamedKeysAreKept(): void {
		$this->assertSame(['postcode', 'kvk'], $this->resolved(['postcode', '', 7, null, 'kvk'])->getBlockingKeys());
	}

	public function testBlockingKeysThatAreNotAListAreNone(): void {
		$this->assertSame([], $this->resolved('postcode')->getBlockingKeys());
	}
}
