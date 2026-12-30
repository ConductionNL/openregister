<?php

/**
 * The flow service registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Search\FlowTasksProvider;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The wiring behind FlowRegistrar.
 *
 * FlowRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the interface bindings of the Processes area and the lifecycle's
 * answer to property-level access. The flow run guards, the shared run context
 * and the loop step dispatcher are registered by FlowRunWiring; the lifecycle's
 * request state and the task services built by hand by FlowTaskWiring.
 *
 * Application::register() calls register() once.
 */
final class FlowWiring {

	/**
	 * The file of interface => the class bound to it.
	 */
	public const MAP_FILE = __DIR__ . '/flow-wiring-bindings.json';

	/**
	 * The decoded pairs, read once per process.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $pairs = null;

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * These are the Processes area's own interfaces: an area binds its own
	 * classes, so no lower area's map names them. Read here rather than through
	 * BindingMap, which counts to Configuration: Processes comes before
	 * Configuration in the area order and may not use it.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return self::$pairs ??= json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
	}//end bindings()

	/**
	 * Register the flow run guards, the run context, the step dispatcher, the field rules source, the bindings and the flow tasks search provider.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		FlowRunWiring::register(context: $context);
		self::registerFieldRulesSource(context: $context);
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::bindings());

		FlowTaskWiring::register(context: $context);

		// The flow tasks the searcher would see in their inbox (flow-task-search-provider).
		$context->registerSearchProvider(FlowTasksProvider::class);
	}//end register()

	/**
	 * Answer property-level access's field rules port with the lifecycle state resolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private static function registerFieldRulesSource(IRegistrationContext $context): void {
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: [FieldRulesSourceInterface::class => StateFieldRuleResolver::class]);
	}//end registerFieldRulesSource()

}//end class
