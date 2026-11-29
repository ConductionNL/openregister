# Tasks

- [x] 1.1 `TagCaller` (TaggingHandler's caller, in place of the bare session) creates an `object:<uuid>` or `portaliq-form-field:<field>` tag as openregister's file account when the caller has no user, restoring the empty subject and the incognito state afterwards.
  - Test: `TaggingHandlerAnonymousCreateTest`
- [x] 1.2 Any other label, a bare prefix, and every create by a signed-in caller go to Nextcloud as before.
  - Test: `TaggingHandlerAnonymousCreateTest`
- [ ] 2.1 Live: portaliq's anonymous landing-page upload stores the file tagged `portaliq-form-field:<field>` and `object:<uuid>` (portaliq `anonymous-form-file-upload` T7).
