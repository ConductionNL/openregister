<?php

/**
 * ObjectTransferInput: the root and the transfer an object graph transfer request names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectTransferInput;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Organisation\GraphTransferRequest;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ObjectTransferInput::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(GraphTransferRequest::class)]
#[UsesClass(WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
class ObjectTransferInputTest extends TestCase {

	/**
	 * The input over a request body and a read path.
	 *
	 * @param array<string, mixed>      $body    The request parameters.
	 * @param ObjectOperationsInterface $objects The read path.
	 *
	 * @return ObjectTransferInput
	 */
	private function input(array $body, ?ObjectOperationsInterface $objects = null): ObjectTransferInput {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => $body[$key] ?? $default);

		return new ObjectTransferInput(request: $request, objects: $objects ?? $this->createMock(ObjectOperationsInterface::class));
	}

	public function testTheRootIsReadAsTheCallerInItsRegisterAndSchemaAsALookup(): void {
		(new WriteCause())->reset();
		$root    = new ObjectEntity();
		$seen    = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			static function (string $id, ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use (&$seen, $root): ObjectEntity {
				$seen = [$id, $options, $_rbac, $_multitenancy, (new WriteCause())->current()['cause']];
				return $root;
			}
		);

		$this->assertSame($root, $this->input(body: [], objects: $objects)->root(register: 'zaken', schema: 'zaak', id: 'case-1'));
		$this->assertSame('case-1', $seen[0]);
		$this->assertEquals(new ObjectFindOptions(register: 'zaken', schema: 'zaak', render: false, audit: false), $seen[1]);
		$this->assertTrue($seen[2]);
		$this->assertFalse($seen[3]);
		$this->assertSame(WriteCause::LOOKUP, $seen[4]);
		$this->assertSame(WriteCause::PERSON, (new WriteCause())->current()['cause']);
	}

	public function testARootTheReadRefusesIsNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('not yours'));

		$this->assertNull($this->input(body: [], objects: $objects)->root(register: 'zaken', schema: 'zaak', id: 'case-1'));
	}

	public function testTheTransferRequestCarriesTargetPoliciesAndDepthFromTheBody(): void {
		$root = new ObjectEntity();

		$this->assertEquals(
			new GraphTransferRequest(root: $root, target: 'org-b', policies: ['10' => 'move', '11' => ''], depth: 2),
			$this->input(body: ['targetOrganisation' => 'org-b', 'policies' => [10 => 'move', 11 => ['nested']], 'depth' => '2'])
				->transferRequest(root: $root)
		);
	}

	public function testAnEmptyOrMalformedBodyAsksForNoTargetNoPoliciesAndDepthOne(): void {
		$root = new ObjectEntity();
		$none = new GraphTransferRequest(root: $root, target: '', policies: [], depth: 1);

		$this->assertEquals($none, $this->input(body: [])->transferRequest(root: $root));
		$this->assertEquals($none, $this->input(body: ['targetOrganisation' => ['org-b'], 'policies' => 'move'])->transferRequest(root: $root));
	}

	public function testTheApprovalIsTheBodysDigestOrEmpty(): void {
		$this->assertSame('digest-1', $this->input(body: ['approval' => 'digest-1'])->approval());
		$this->assertSame('', $this->input(body: [])->approval());
	}
}
