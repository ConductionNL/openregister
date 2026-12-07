<?php

/**
 * Builds the controller that answers a batched list read, and runs its index().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use Exception;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Container\ContainerInterface;

/**
 * A fresh ObjectsController per read, on the read's own request, with the
 * container's shared services: what the dispatcher would build for its GET.
 *
 * The two optional closures replace the construction and the call (tests);
 * without them a read is answered by ObjectsController::index().
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadControllers {

	/**
	 * Build on OpenRegister's container.
	 *
	 * @param ContainerInterface $container     The container (controller services, object service).
	 * @param Closure|null       $controllerFor Builds a read's controller from its request.
	 * @param Closure|null       $index         Answers a read with its controller, register and schema.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ?Closure $controllerFor = null,
		private readonly ?Closure $index = null,
	) {
	}//end __construct()

	/**
	 * The request one read's controller is built on.
	 *
	 * @param IRequest $request  The batch request (the caller).
	 * @param string   $query    The read's query string.
	 * @param string   $register The register the read names.
	 * @param string   $schema   The schema the read names.
	 *
	 * @return ObjectReadRequest The read's request.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function readRequest(IRequest $request, string $query, string $register, string $schema): ObjectReadRequest {
		return new ObjectReadRequest(request: $request, query: $query, register: $register, schema: $schema);
	}//end readRequest()

	/**
	 * The controller that answers one read.
	 *
	 * @param ObjectReadRequest $readRequest The read's request.
	 *
	 * @return Controller The controller.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function controllerFor(ObjectReadRequest $readRequest): Controller {
		if ($this->controllerFor !== null) {
			return ($this->controllerFor)($readRequest);
		}

		return new ObjectsController(
			appName: 'openregister',
			request: $readRequest,
			session: $this->container->get(ControllerSession::class),
			services: $this->container->get(ObjectsControllerServices::class)
		);
	}//end controllerFor()

	/**
	 * Answer one read with its controller, as its GET is answered.
	 *
	 * @param Controller $controller The read's controller.
	 * @param string     $register   The register the read names.
	 * @param string     $schema     The schema the read names.
	 *
	 * @return Response The read's response.
	 *
	 * @throws Exception What the action throws.
	 *
	 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
	 */
	public function index(Controller $controller, string $register, string $schema): Response {
		if ($this->index !== null) {
			return ($this->index)($controller, $register, $schema);
		}

		assert($controller instanceof ObjectsController);
		return $controller->index(
			register: $register,
			schema: $schema,
			objectService: $this->container->get(ObjectOperationsInterface::class)
		);
	}//end index()
}//end class
