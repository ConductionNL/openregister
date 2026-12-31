<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The identifier a handoff carries for an embedded object: the first non-empty uuid, id or @id.
 */
#[CoversClass(\OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator::class)]
final class HandoffMappingEvaluatorEmbeddedIdTest extends TestCase {

	public static function embedded(): array {
		return [
			'uuid first'          => [['@id' => 'c', 'id' => 'b', 'uuid' => 'a'], 'a'],
			'id when uuid empty'  => [['uuid' => '', 'id' => 'b', '@id' => 'c'], 'b'],
			'@id last'            => [['id' => 7, '@id' => 'c'], 'c'],
			'nothing to carry'    => [['name' => 'x', 'id' => 7], null],
		];
	}

	#[DataProvider('embedded')]
	public function testTheEmbeddedIdentifierIsCarried(array $value, ?string $expected): void {
		$this->assertSame($expected, (new ReflectionMethod(HandoffMappingEvaluator::class, 'embeddedIdOf'))->invoke(null, $value));
	}
}
