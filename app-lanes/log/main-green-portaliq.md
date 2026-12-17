
## 2026-12-17T21:41:06Z rc-8 (pool)
- portaliq#4677 (non-draft, feature/fix-main-green-portaliq-2026121721b): ListenerRegistrar -> + AccountListenerRegistrar, ExternalEventListenerRegistrar; CmsListenerRegistrar -> CmsMediaListenerRegistrar, CmsWriteGuardListenerRegistrar, PortalAdminListenerRegistrar (called in sequence so each event keeps its listener order); PortalShell -> + PortalOverviewShell (keys read one by one, same order). Source-reading tests repointed (5 PHPUnit listener tests, notices.spec.mjs, block-notes.spec.mjs).
- Left: NotificationDispatchJob 15, PortalIdentityMailer 16 (IL10N/IEMailTemplate/IMessage/DateTime helpers: compose part could move to a PortalIdentityMailComposer), SiteShell 17, PortalTimelineController 19.
