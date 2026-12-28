<?php

/**
 * PortalRouteValues
 *
 * What the portal property middleware reads from an objects route: the route
 * schema's property definitions, the values a write sends and the stored
 * object a write would change.
 *
 * The object service is NOT taken in the constructor. Nextcloud builds every
 * app-scoped middleware for every OpenRegister request, and the object service
 * is the largest graph the app has (~12-16 ms to construct): requests that
 * never touch an object (settings, setup, flow tasks, dashboards) paid for it
 * through the middleware's constructor alone. It is only needed for a portal
 * write, so it is resolved there, once.
 *
 * @category  Middleware
 * @package   OCA\OpenRegister\Middleware\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The schema, sent values and stored object of a portal request on an objects route.
 *
 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
 */
class PortalRouteValues {

	/**
	 * Route parameters that arrive among the body's keys and are no property.
	 *
	 * @var array<int, string>
	 */
	private const ROUTE_KEYS = ['register', 'schema'];

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request   The request.
	 * @param SchemaMapperInterface $schemas   Resolves the route's schema.
	 * @param ContainerInterface    $container Resolves the object service on a portal write.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly SchemaMapperInterface $schemas,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The object service, resolved on first use.
	 *
	 * @return ObjectOperationsInterface The object service, reading through RBAC.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * The route schema's property definitions, or none when the schema cannot be resolved.
	 *
	 * Read past RBAC and multitenancy: only the declarations are used, and
	 * whether the caller may reach the objects is the controller's decision.
	 * No definitions means every property reads as `none`: fail closed.
	 *
	 * @return array<string, mixed> The definitions by name.
	 */
	public function properties(): array {
		$id = $this->request->getParam('schema');
		if (is_string($id) === false && is_int($id) === false) {
			return [];
		}

		try {
			$properties = $this->schemas->find($id, _rbac: false, _multitenancy: false)->getProperties();
		} catch (Throwable $e) {
			return [];
		}

		return $properties;
	}//end properties()

	/**
	 * The values the write sends, without the route parameters.
	 *
	 * @return array<string, mixed> The values.
	 */
	public function body(): array {
		$params = $this->request->getParams();

		return array_diff_key($params, array_flip(self::ROUTE_KEYS));
	}//end body()

	/**
	 * The stored values a write would change, read as the caller may read them; null for a create or an object the caller cannot read.
	 *
	 * @param string $methodName The write.
	 *
	 * @return array<string, mixed>|null The stored values.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	public function stored(string $methodName): ?array {
		$id = $this->storedId(methodName: $methodName);
		if ($id === null) {
			return null;
		}

		$object = $this->storedObject(id: $id);
		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return (array)$object->getObject();
	}//end stored()

	/**
	 * The stored object the request addresses, or null when the caller may not read it.
	 *
	 * Nothing stored the caller may read: the write is judged as a create, the
	 * stricter reading. The controller answers the miss.
	 *
	 * @param string $id The addressed object id.
	 *
	 * @return mixed The object as the object service returns it, or null.
	 */
	private function storedObject(string $id): mixed {
		try {
			$objects = $this->objects();
			$objects->setRegister((string)$this->request->getParam('register'));
			$objects->setSchema((string)$this->request->getParam('schema'));
			$objects->setObject($id);
			return $objects->getObject();
		} catch (Throwable $e) {
			return null;
		}
	}//end storedObject()

	/**
	 * The id of the object a write changes; null for a create or a request without a usable id.
	 *
	 * @param string $methodName The write.
	 *
	 * @return string|null The id.
	 */
	private function storedId(string $methodName): ?string {
		$id = $this->request->getParam('id');
		if ($methodName === 'create' || (is_string($id) === false && is_int($id) === false)) {
			return null;
		}

		return (string)$id;
	}//end storedId()
}//end class
