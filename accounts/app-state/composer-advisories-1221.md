# composer-advisories-1221 progress (dd-1, 2026-12-21T09:23:08Z)

Route that works from the cloud sandbox: fetch composer.json/.lock from raw.githubusercontent (main), `composer update twig/twig [phpseclib/phpseclib] --with-all-dependencies --no-install --no-scripts --no-plugins` in a scratch dir (seconds), then a sparse shallow clone (`--depth 1 --filter=blob:none --no-checkout`, sparse-checkout /composer.lock) to commit and push; the git-data API (blobs/trees) is refused by the proxy. Only extra package that moves: symfony/polyfill-mbstring 1.43.3 -> 1.44.1 (required by twig 3.32.1).

| repo | result |
|---|---|
| openregister | twig bump pushed onto #16572 (phpseclib 4.0.5 PR, e486b040), title/body updated |
| opencatalogi | #3822 twig |
| hermiq | #2525 twig |
| portaliq | #4869 twig (identical change also on #4826; merges cleanly either order) |
| launchpad | #4586 twig |
| keepiq | #2364 twig + phpseclib 4.0.5 |
| filinq | #2995 twig |
| shillinq | #4095 twig |
| decidiq | #3147 twig |
| buildiq | #2543 twig |
| humaniq | #1653 twig |
| stackiq | #2912 twig (identical change also on #2905) |
| learniq | #3539 twig |
| larpinq | #1421 twig |
| thematiq | #3674 twig (unblocks #3671) |
| planninq | #1710 twig |
| dossiq, integriq, pipelinq, openconnector | already fixed on main (twig 3.32.1, phpseclib 3.0.60) |
| versioniq | no twig/phpseclib in lock |
| docudesk | push refused (Claude GitHub App not on the repo); lock bump ready, not retried |
| mydash | push refused (403); twig 3.24.0 + 8 other advisories; not retried |
