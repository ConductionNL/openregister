<?php

/**
 * A reader who may not update an object cannot write relation rows onto it or withdraw its prose references.
 *
 * Before this check, reading the source object was enough for addLink (an
 * external address or a prose reference) and for removeReferences, so anybody
 * who could see an object could change what hangs off it, including
 * withdrawing a reference another person's text had recorded (hydra gate
 * no-admin-idor, flow-engine-unification 7.2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectRelationsController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Export\ExportGate;
use OCA\OpenRegister\Service\Object\ObjectReadAccess;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectTreeService;
use OCA\OpenRegister\Service\Relation\RelationGraphService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectRelationsControllerFactory;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The update right on the source object gates every relation-row write and prose withdrawal.
 */
class ObjectRelationsControllerUpdateRightTest extends TestCase {
	/**
	 * The relation store double.
	 *
	 * @var ObjectRelationService&MockObject
	 */
	private ObjectRelationService&MockObject $relations;

	/**
	 * The update-right checks the controller asked.
	 *
	 * @var array<int, PermissionAsk>
	 */
	private array $asked = [];

	/**
	 * Build the controller for a caller who can read every object and holds the update right or not.
	 *
	 * @param array<string, mixed> $params    The request parameters.
	 * @param bool                 $mayUpdate Whether the caller holds the update right.
	 * @param Schema|null          $schema    The schema the object resolves to; null when it does not resolve.
	 *
	 * @return ObjectRelationsController The controller.
	 */
	private function controller(array $params, bool $mayUpdate, ?Schema $schema = new Schema()): ObjectRelationsController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$access = $this->createMock(originalClassName: ObjectReadAccess::class);
		$access->method('readable')->willReturnCallback(
			static function (string $register, string $schema, string $id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid($id);
				$object->setRegister('3');
				$object->setSchema('4');
				$object->setOwner('someone-else');

				return $object;
			}
		);
		$access->method('schemaOf')->willReturn($schema);

		$permissions = $this->createMock(originalClassName: PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($mayUpdate): bool {
				$this->asked[] = $ask;

				return $mayUpdate;
			}
		);

		$registerMapper = $this->createMock(originalClassName: RegisterMapper::class);
		$registerMapper->method('find')->willReturn(new Register());

		$this->relations = $this->createMock(originalClassName: ObjectRelationService::class);

		return ObjectRelationsControllerFactory::create(
			appName: 'openregister',
			request: $request,
			relations: $this->relations,
			graphs: $this->createMock(originalClassName: RelationGraphService::class),
			objectService: $this->createMock(originalClassName: ObjectService::class),
			exportGate: $this->createMock(originalClassName: ExportGate::class),
			access: $access,
			trees: $this->createMock(originalClassName: ObjectTreeService::class),
			purposeGuard: $this->createMock(originalClassName: PurposeGuard::class),
			registerMapper: $registerMapper,
			permissions: $permissions
		);
	}//end controller()

	/**
	 * A response's status and body.
	 *
	 * @param JSONResponse $response The response.
	 *
	 * @return array<int, mixed> The status and the body.
	 */
	private function outcome(JSONResponse $response): array {
		return [$response->getStatus(), $response->getData()];
	}//end outcome()

	/**
	 * A reader without the update right cannot add an external address.
	 *
	 * @return void
	 */
	public function testAReaderCannotAddAnExternalLink(): void {
		$controller = $this->controller(params: ['url' => 'https://example.org'], mayUpdate: false);
		$this->relations->expects($this->never())->method('addExternalLink');

		$this->assertSame(
			expected: [403, ['error' => 'You may not change this object.']],
			actual: $this->outcome(response: $controller->addLink(register: 'r', schema: 's', id: 'a'))
		);
		$this->assertCount(expectedCount: 1, haystack: $this->asked);
		$this->assertSame(expected: 'update', actual: $this->asked[0]->action);
	}//end testAReaderCannotAddAnExternalLink()

	/**
	 * A reader without the update right cannot record a prose reference.
	 *
	 * @return void
	 */
	public function testAReaderCannotRecordAProseReference(): void {
		$controller = $this->controller(params: ['target' => 'b', 'anchor' => 'p1'], mayUpdate: false);
		$this->relations->expects($this->never())->method('recordProseReference');

		$this->assertSame(expected: 403, actual: $controller->addLink(register: 'r', schema: 's', id: 'a')->getStatus());
	}//end testAReaderCannotRecordAProseReference()

	/**
	 * A reader without the update right cannot withdraw a text's references.
	 *
	 * @return void
	 */
	public function testAReaderCannotWithdrawReferences(): void {
		$controller = $this->controller(params: [], mayUpdate: false);
		$this->relations->expects($this->never())->method('withdrawProseReferences');

		$this->assertSame(
			expected: [403, ['error' => 'You may not change this object.']],
			actual: $this->outcome(response: $controller->removeReferences(register: 'r', schema: 's', id: 'a', anchor: 'p1'))
		);
	}//end testAReaderCannotWithdrawReferences()

	/**
	 * An unresolvable schema refuses rather than allows.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaRefuses(): void {
		$controller = $this->controller(params: [], mayUpdate: true, schema: null);
		$this->relations->expects($this->never())->method('withdrawProseReferences');

		$this->assertSame(expected: 403, actual: $controller->removeReferences(register: 'r', schema: 's', id: 'a', anchor: 'p1')->getStatus());
		$this->assertSame(expected: [], actual: $this->asked);
	}//end testAnUnresolvableSchemaRefuses()

	/**
	 * With the update right the write goes through, asked about that object and its owner.
	 *
	 * @return void
	 */
	public function testAnUpdaterWithdrawsReferences(): void {
		$controller = $this->controller(params: [], mayUpdate: true);
		$this->relations->expects($this->once())->method('withdrawProseReferences')->with('a', 'p1')->willReturn(1);

		$this->assertSame(
			expected: [200, ['removed' => 1]],
			actual: $this->outcome(response: $controller->removeReferences(register: 'r', schema: 's', id: 'a', anchor: 'p1'))
		);
		$this->assertSame(expected: 'update', actual: $this->asked[0]->action);
		$this->assertSame(expected: 'someone-else', actual: $this->asked[0]->objectOwner);
	}//end testAnUpdaterWithdrawsReferences()
}//end class
