<?php

/**
 * OpenRegister ObjectTransferInput
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Organisation\GraphTransferRequest;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IRequest;
use Throwable;

/**
 * What an object graph transfer request asks for: the root as the caller may read it, and the transfer its body names.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
final class ObjectTransferInput {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request The request whose body names the transfer.
	 * @param ObjectOperationsInterface $objects Reads the root as the caller.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The root as the caller may read it, in its register and schema, or null.
	 *
	 * The root is read unrendered and without a read audit row: an administrator moving the graph is a lookup,
	 * not a person opening the object.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The object id or uuid.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function root(string $register, string $schema, string $id): ?ObjectEntity {
		$options = new ObjectFindOptions(register: $register, schema: $schema, render: false, audit: false);

		try {
			return (new WriteCause())->asLookup(fn () => $this->objects->find(
				id: $id,
				options: $options,
				_rbac: true,
				_multitenancy: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end root()

	/**
	 * The transfer the body asks for, of this root.
	 *
	 * @param ObjectEntity $root The root as the caller may read it.
	 *
	 * @return GraphTransferRequest
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function transferRequest(ObjectEntity $root): GraphTransferRequest {
		return new GraphTransferRequest(root: $root, target: $this->target(), policies: $this->policies(), depth: $this->depth());
	}//end transferRequest()

	/**
	 * The approval the body carries: the digest of the preview the caller approved.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function approval(): string {
		return (string)$this->request->getParam('approval', '');
	}//end approval()

	/**
	 * The target organisation uuid from the body.
	 *
	 * @return string
	 */
	private function target(): string {
		$target = $this->request->getParam('targetOrganisation', '');

		if (is_string($target) === false) {
			return '';
		}

		return $target;
	}//end target()

	/**
	 * The policy per schema id from the body; a non-object body names no policy.
	 *
	 * @return array<string, string>
	 */
	private function policies(): array {
		$policies = $this->request->getParam('policies', []);
		if (is_array($policies) === false) {
			return [];
		}

		$named = [];
		foreach ($policies as $schema => $policy) {
			$named[(string)$schema] = '';
			if (is_string($policy) === true) {
				$named[(string)$schema] = $policy;
			}
		}

		return $named;
	}//end policies()

	/**
	 * How far the relations are followed, from the body.
	 *
	 * @return int
	 */
	private function depth(): int {
		return (int)$this->request->getParam('depth', 1);
	}//end depth()
}//end class
