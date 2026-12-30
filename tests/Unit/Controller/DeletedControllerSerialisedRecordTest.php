<?php

/**
 * DeletedController: an audit record that cannot be written as JSON, or whose
 * JSON form is not an object, serialises to an empty array.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use JsonSerializable;
use OCA\OpenRegister\Controller\Support\DeletedDestructionSteps;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\Support\DeletedDestructionSteps::class)]
class DeletedControllerSerialisedRecordTest extends TestCase {

	/**
	 * Only a JSON-serialisable record with an object form is written out.
	 *
	 * @return void
	 */
	public function testOnlyARecordWithAnObjectJsonFormIsWrittenOut(): void {
		$serialise = new ReflectionMethod(DeletedDestructionSteps::class, 'serialisedRecord');

		$this->assertSame([], $serialise->invoke(null, $this->createMock(AuditRecordInterface::class)));

		$scalar = $this->createMockForIntersectionOfInterfaces([AuditRecordInterface::class, JsonSerializable::class]);
		$scalar->method('jsonSerialize')->willReturn('not an object');
		$this->assertSame([], $serialise->invoke(null, $scalar));

		$record = $this->createMockForIntersectionOfInterfaces([AuditRecordInterface::class, JsonSerializable::class]);
		$record->method('jsonSerialize')->willReturn(['id' => 3, 'action' => 'object.restored']);
		$this->assertSame(['id' => 3, 'action' => 'object.restored'], $serialise->invoke(null, $record));
	}//end testOnlyARecordWithAnObjectJsonFormIsWrittenOut()
}//end class
