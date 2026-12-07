# Tasks

- [x] 1.1 `TagCaller` (TaggingHandler's caller, in place of the bare session) creates an `object:<uuid>` or `portaliq-form-field:<field>` tag as openregister's file account when the caller has no user, restoring the empty subject and the incognito state afterwards.
  - Test: `TaggingHandlerAnonymousCreateTest`
- [x] 1.2 Any other label, a bare prefix, and every create by a signed-in caller go to Nextcloud as before.
  - Test: `TaggingHandlerAnonymousCreateTest`
- [x] 2.1 Live: portaliq's anonymous landing-page upload stores the file tagged `portaliq-form-field:<field>` and `object:<uuid>` (portaliq `anonymous-form-file-upload` T7).
  - 5 Dec 2026 (or-x5): live on NC 34 + PostgreSQL 16, OpenRegister main, portaliq development. portaliq's own `PortalFileWriter::attachFile()` (what FormUploadController calls after the token check) run as a web request with no user (`\OC::$CLI` false): the file is stored tagged `object:<uuid>` and `portaliq-form-field:<field>`, both newly created. The same write with a label off the allow-list stores the file with only `object:<uuid>` and creates no tag. The landing-page token step itself was not part of this run.
