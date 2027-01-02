<?php

/**
 * What a link holder's request carries.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCP\IRequest;

/**
 * The request reads of the access-link controller: trimmed parameters, the
 * requested capabilities, the link password and the use a request records.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
final class AccessLinkHolderRequest {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * A trimmed string parameter, or null when it is absent or blank.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The value, or null.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function stringParam(string $name): ?string {
		return TrimmedRequestParam::read(request: $this->request, name: $name);
	}//end stringParam()

	/**
	 * The link password: the `X-OpenRegister-Link-Password` header, else the `password` parameter.
	 *
	 * @return string|null The password, or null.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function password(): ?string {
		$header = trim((string)$this->request->getHeader('X-OpenRegister-Link-Password'));
		if ($header !== '') {
			return $header;
		}

		return $this->stringParam(name: 'password');
	}//end password()

	/**
	 * The requested capabilities: a list, or a comma-separated string; only strings are kept.
	 *
	 * @return array<int, string> The capabilities.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function capabilitiesParam(): array {
		$value = $this->request->getParam('capabilities', []);

		if (is_string($value) === true) {
			$value = explode(',', $value);
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end capabilitiesParam()

	/**
	 * The use a request through the link records, with the caller's address.
	 *
	 * @param string            $act    The act.
	 * @param ObjectEntity|null $object The subject object, when there is one.
	 *
	 * @return AccessLinkUse The use.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function useOf(string $act, ?ObjectEntity $object): AccessLinkUse {
		return new AccessLinkUse(
			act: $act,
			object: $object,
			ipAddress: $this->request->getRemoteAddress()
		);
	}//end useOf()
}//end class
