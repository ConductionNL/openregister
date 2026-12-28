<?php

/**
 * OpenRegister ObjectTransferController
 *
 * POST /api/objects/{register}/{schema}/{id}/transfer/preview and
 * POST /api/objects/{register}/{schema}/{id}/transfer: move an object and the
 * objects its relations reach to another organisation under a policy per
 * object type, previewed first and run only on the approved preview
 * (several-legal-entities-in-one-instance, section 2). Administrators only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Organisation\GraphTransferRequest;
use OCA\OpenRegister\Service\Organisation\ObjectGraphTransfer;
use OCA\OpenRegister\Service\Organisation\ObjectGraphTransferRefusal;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Previews and runs an object graph transfer between organisations.
 *
 * Both routes are administrator-only: no NoAdminRequired attribute, so the
 * framework refuses anybody else before the action runs.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
class ObjectTransferController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request  The request.
	 * @param ObjectOperationsInterface $objects  Reads the root as the caller.
	 * @param ObjectGraphTransfer       $transfer Plans and runs the transfer.
	 * @param LoggerInterface           $logger   Logs a transfer that failed while writing.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectGraphTransfer $transfer,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The plan: every object the transfer reaches with its policy, and the digest that approves it.
	 *
	 * Body: `targetOrganisation` (uuid), `policies` (`{schemaId: move|copy|drop}`), optional `depth` (1 to 3).
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The root object's id or uuid.
	 *
	 * @return JSONResponse The plan, or the refusal with its status.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function preview(string $register, string $schema, string $id): JSONResponse {
		$root = $this->read(id: $id, options: self::rootOptions(register: $register, schema: $schema));
		if ($root === null) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			return new JSONResponse(
				$this->transfer->preview(request: $this->transferRequest(root: $root))
			);
		} catch (ObjectGraphTransferRefusal $e) {
			return new JSONResponse(['message' => $e->getMessage()], $e->getCode());
		}
	}//end preview()

	/**
	 * Run the transfer the caller approved: the same body as the preview plus `approval`, the preview's digest.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 * @param string $id       The root object's id or uuid.
	 *
	 * @return JSONResponse What moved, was copied and was dropped, with the correlation; or the refusal.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function run(string $register, string $schema, string $id): JSONResponse {
		$root = $this->read(id: $id, options: self::rootOptions(register: $register, schema: $schema));
		if ($root === null) {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->transferred(root: $root, id: $id);
	}//end run()

	/**
	 * Transfer the object's graph, answering a refusal with its own status.
	 *
	 * @param ObjectEntity $root The object the transfer starts from.
	 * @param string       $id   The object id as the request named it.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	private function transferred(ObjectEntity $root, string $id): JSONResponse {
		try {
			return new JSONResponse(
				$this->transfer->transfer(
					request: $this->transferRequest(root: $root),
					approval: (string)$this->request->getParam('approval', '')
				)
			);
		} catch (ObjectGraphTransferRefusal $e) {
			return new JSONResponse(['message' => $e->getMessage()], $e->getCode());
		} catch (Throwable $e) {
			return $this->failed(id: $id, failure: $e);
		}
	}//end transferred()

	/**
	 * Log a transfer that failed and was rolled back, and answer 500.
	 *
	 * @param string    $id      The object id as the request named it.
	 * @param Throwable $failure The failure.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
	 */
	private function failed(string $id, Throwable $failure): JSONResponse {
		$this->logger->error(
			message: '[ObjectTransferController] The transfer failed and was rolled back',
			context: ['file' => __FILE__, 'line' => __LINE__, 'object' => $id, 'exception' => $failure->getMessage()]
		);

		return new JSONResponse(['message' => 'The transfer failed and nothing was changed'], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failed()

	/**
	 * The root as the caller may read it, or null.
	 *
	 * @param string            $id      The object id or uuid.
	 * @param ObjectFindOptions $options The root's register and schema (see rootOptions()).
	 *
	 * @return ObjectEntity|null
	 */
	private function read(string $id, ObjectFindOptions $options): ?ObjectEntity {
		try {
			// An administrator moving the graph is a lookup, not a person opening the object.
			return (new WriteCause())->asLookup(fn () => $this->objects->find(
				id: $id,
				options: $options,
				_rbac: true,
				_multitenancy: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end read()

	/**
	 * How the root is read: in its register and schema, unrendered and without a read audit row.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The schema id or slug.
	 *
	 * @return ObjectFindOptions
	 */
	private static function rootOptions(string $register, string $schema): ObjectFindOptions {
		return new ObjectFindOptions(register: $register, schema: $schema, render: false, audit: false);
	}//end rootOptions()

	/**
	 * The transfer the body asks for, of this root.
	 *
	 * @param ObjectEntity $root The root as the caller may read it.
	 *
	 * @return GraphTransferRequest
	 */
	private function transferRequest(ObjectEntity $root): GraphTransferRequest {
		return new GraphTransferRequest(root: $root, target: $this->target(), policies: $this->policies(), depth: $this->depth());
	}//end transferRequest()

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
