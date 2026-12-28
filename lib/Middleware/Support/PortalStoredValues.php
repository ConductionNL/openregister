<?php

/**
 * The stored values a portal write would change, read as the caller may read them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the object a portal write targets, through the object service resolved on first use.
 *
 * The object service is resolved here and not in the middleware's
 * constructor: Nextcloud builds every app-scoped middleware for every
 * OpenRegister request, and the object service is the largest graph the app
 * has. Only a portal write needs it.
 *
 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
 */
final class PortalStoredValues {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request   The request naming register, schema and id.
	 * @param ContainerInterface $container Resolves the object service.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The stored values a write would change; null for a create or an object the caller cannot read.
	 *
	 * @param string $methodName The write.
	 *
	 * @return array<string, mixed>|null The stored values.
	 *
	 * @spec openspec/changes/a-property-says-what-the-portal-may-do-with-it/specs/schema-property-exploration/spec.md#requirement-a-property-declares-what-the-portal-may-do-with-it
	 */
	public function of(string $methodName): ?array {
		$id = $this->storedId(methodName: $methodName);
		if ($id === null) {
			return null;
		}

		try {
			$object = $this->read(id: $id);
		} catch (Throwable $e) {
			// Nothing stored the caller may read: the write is judged as a
			// create, the stricter reading. The controller answers the miss.
			return null;
		}

		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return (array)$object->getObject();
	}//end of()

	/**
	 * Read the object with the route's register and schema, through RBAC.
	 *
	 * @param string $id The object id.
	 *
	 * @return mixed The object, as the object service answers it.
	 */
	private function read(string $id): mixed {
		$objects = $this->objects();
		$objects->setRegister((string)$this->request->getParam('register'));
		$objects->setSchema((string)$this->request->getParam('schema'));
		$objects->setObject($id);

		return $objects->getObject();
	}//end read()

	/**
	 * The object service, resolved on first use.
	 *
	 * @return ObjectOperationsInterface The object service, reading through RBAC.
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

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
