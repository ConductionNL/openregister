# Seeding as drafts: the working defaults and an app's own seed

An administrator can stage the values an instance would start with as a draft
set, review them, and deploy them like any other configuration change. Nothing
is live until the set is deployed, and a value the instance already sets is
skipped and named in the answer.

## The working defaults

`POST /index.php/apps/openregister/api/configuration/seed` (administrators
only) opens a draft set with OpenRegister's own defaults (access control,
multitenancy, organisations, retention, archival, objects, files, LLM).
An optional `name` names the set.

## An app's own seed

A leaf app whose repair step seeds configuration can offer the same values as
drafts: `POST /index.php/apps/openregister/api/configuration/seed/{provider}`
(administrators only). It answers 201 with the set, what was staged and what
was skipped, and 404 when no installed app offers that provider.

The app implements `OCA\OpenRegister\Service\ConfigurationDeployment\SeedActionProviderInterface`:

- `getId()`: the provider id in the route, lower-case letters, digits and dashes (normally the app id);
- `getLabel()`: what the seed stages, used in the set's name and description;
- `seedEntries()`: the values, each `layer` (`instance`, `register`, `bundle` or `subject`),
  `layerRef` (null on the instance layer, required on the others), `configKey` and `value`.

and adds it in a listener on `RegisterSeedActionProvidersEvent`:

```php
class SeedProviderListener implements IEventListener {
	public function __construct(private readonly MySeedProvider $provider) {
	}

	public function handle(Event $event): void {
		if ($event instanceof RegisterSeedActionProvidersEvent) {
			$event->registerProvider($this->provider);
		}
	}
}
```

registered in the app's `Application::register()` with
`$context->registerEventListener(RegisterSeedActionProvidersEvent::class, SeedProviderListener::class)`.

An entry with an unknown layer, an empty key, or no reference on a layer that
needs one is skipped and named, never staged half.
