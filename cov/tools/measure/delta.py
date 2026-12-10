import json
S='/home/rubenlinde/sig-lanes/il3/state/cov/'
import subprocess
old=json.loads(subprocess.run(['git','-C',S,'show','HEAD:cov/coverage.json'],capture_output=True,text=True).stdout)
new=json.load(open(S+'coverage-2026-12-10.json')); m={a['app']:a for a in json.load(open('/home/rubenlinde/sig-lanes/cov-measure/out/measure.json'))}
oa={a['app']:a for a in old['apps']}
def pc(a,b): return '%.1f'%(100*a/b) if b else '0.0'
o=[]
W=o.append
W('# Coverage delta, 7 Dec to 10 Dec 2026\n')
W('Measured on fresh shallow clones of 20 fleet apps (openregister, thematiq, launchpad on main, the rest on development). Raw numbers: `cov/coverage-2026-12-10.json` (also copied to `cov/coverage.json`). Method notes are in its `method` field. A Newman hit means a collection sends a request that matches the route, not that the assertions are strong. Short version: PHPUnit is the committed `.coverage-baseline` floor (no pcov run), Newman is routes hit by a collection, Playwright is gate-19 report mode on the full tree.\n')
fo,fn=old['fleet'],new['fleet']
W('## Fleet totals\n')
W('| axis | 7 Dec | 10 Dec |\n|---|---|---|')
W('| PHPUnit baseline floor, weighted by lib files | %s%% | %s%% |'%(fo['phpunit']['baseline_weighted'],fn['phpunit']['baseline_weighted']))
W('| PHPUnit lib files not referenced by any test | %d of %d | %d of %d |'%(fo['phpunit']['unref'],fo['phpunit']['lib'],fn['phpunit']['unref'],fn['phpunit']['lib']))
W('| PHPUnit lib files without a dedicated XTest | %d | %d |'%(fo['phpunit']['nodd'],fn['phpunit']['nodd']))
W('| Newman API routes hit by any collection | %d of %d (%s%%) | %d of %d (%s%%) |'%(fo['newman']['any'],fo['newman']['api'],pc(fo['newman']['any'],fo['newman']['api']),fn['newman']['any'],fn['newman']['api'],pc(fn['newman']['any'],fn['newman']['api'])))
W('| Newman API routes hit by a collection CI runs | %d (%s%%) | %d (%s%%) |'%(fo['newman']['ci'],pc(fo['newman']['ci'],fo['newman']['api']),fn['newman']['ci'],pc(fn['newman']['ci'],fn['newman']['api'])))
xo,xn=fo['newman_excl_openregister'],fn['newman_excl_openregister']
W('| Newman CI-run, without openregister | %d of %d (%s%%) | %d of %d (%s%%) |'%(xo['api_routes_hit_ci_run_collection'],xo['routes_api'],pc(xo['api_routes_hit_ci_run_collection'],xo['routes_api']),xn['api_routes_hit_ci_run_collection'],xn['routes_api'],pc(xn['api_routes_hit_ci_run_collection'],xn['routes_api'])))
po,pn=fo['playwright'],fn['playwright']
for k in ['covered','excluded','uncovered']:
    W('| Playwright scenarios %s | %d (%s%%) | %d (%s%%) |'%(k,po[k],pc(po[k],po['scenarios']),pn[k],pc(pn[k],pn['scenarios'])))
W('| Playwright scenarios total / covered thinly | %d / %d | %d / %d |\n'%(po['scenarios'],po['covered_thinly'],pn['scenarios'],pn['covered_thinly']))
W('Caveats: the 7 Dec numbers came from a tool that is gone, so 10 Dec was rebuilt to the same definitions. Newman jumped because the newman lanes added whole collections (and dossiq now runs Newman in CI). versioniq routes are counted deduplicated (105; 7 Dec counted 210 with /api/v1 twins). API route here means a route with an `/api` path segment, which also counts `/portal/api` in portaliq and pipelinq. The PHPUnit floor is a CI minimum, not a measured value, and only moves when a lane raises it. Buildiq floor went 79 to 98.23, for example.\n')
W('## PHPUnit per app (baseline floor %, lib files, files no test references)\n')
W('| app | 7 Dec | 10 Dec | lib files | unreferenced 7 Dec | unreferenced 10 Dec |\n|---|---|---|---|---|---|')
for a in new['apps']:
    p=a['phpunit'];q=oa[a['app']]['phpunit']
    W('| %s | %s | %s | %d | %d | %d |'%(a['app'],q['coverage_baseline_line_pct'],p['coverage_baseline_line_pct'],p['lib_php_files'],q['lib_unreferenced_by_any_test'],p['lib_unreferenced_by_any_test']))
W('\n## Newman per app (API routes hit by a collection CI runs, of API routes)\n')
W('| app | 7 Dec | 10 Dec | uncovered now |\n|---|---|---|---|')
for a in new['apps']:
    n=a['newman'];q=oa[a['app']]['newman']
    W('| %s | %d of %d (%s%%) | %d of %d (%s%%) | %d |'%(a['app'],q['api_routes_hit_ci_run_collection'],q['routes_api'],pc(q['api_routes_hit_ci_run_collection'],q['routes_api']),n['api_routes_hit_ci_run_collection'],n['routes_api'],pc(n['api_routes_hit_ci_run_collection'],n['routes_api']),n['routes_api']-n['api_routes_hit_ci_run_collection']))
W('\n## Playwright per app (scenarios covered, excluded, uncovered)\n')
W('| app | covered 7 Dec | covered 10 Dec | excluded 10 Dec | uncovered 7 Dec | uncovered 10 Dec | thin 10 Dec |\n|---|---|---|---|---|---|---|')
for a in new['apps']:
    p=a['playwright'];q=oa[a['app']]['playwright']
    W('| %s | %d | %d | %d | %d | %d | %d |'%(a['app'],q['covered'],p['covered'],p['excluded'],q['uncovered'],p['uncovered'],p['covered_thinly']))
W('\n## Biggest gaps\n')
W('### PHPUnit\n')
W('Ranked by estimated uncovered lines (non-blank lib lines times 100 minus the floor). The floor is a minimum, so the real gap may be smaller.\n')
W('| rank | app | est. uncovered lines | floor | files no test references |\n|---|---|---|---|---|')
r=sorted(new['apps'],key=lambda a:-(a['phpunit']['est_uncovered_loc'] or 0))
for i,a in enumerate(r[:10],1):
    p=a['phpunit'];W('| %d | %s | %d | %s | %d (top dirs: %s) |'%(i,a['app'],p['est_uncovered_loc'],p['coverage_baseline_line_pct'],p['lib_unreferenced_by_any_test'],', '.join('%s %d'%tuple(x) for x in p['unreferenced_top_dirs'][:3])))
W('\nEvery app except openregister (79.05) now has a floor of 98 or higher, so the floor no longer ranks apps. Openregister is the one big PHPUnit gap, and its unreferenced files are mostly Migration. The Kernel dirs in other apps are copies of the shared kernel: test it once in openregister.\n')
W('### Newman\n')
W('Ranked by API routes not hit by a collection CI runs.\n')
W('| rank | app | uncovered routes | biggest uncovered controllers |\n|---|---|---|---|\n'.rstrip('\n'))
r=sorted(new['apps'],key=lambda a:-(a['newman']['routes_api']-a['newman']['api_routes_hit_ci_run_collection']))
for i,a in enumerate(r[:10],1):
    n=a['newman'];W('| %d | %s | %d | %s |'%(i,a['app'],n['routes_api']-n['api_routes_hit_ci_run_collection'],', '.join('%s %d'%tuple(x) for x in m[a['app']]['newman']['_miss_all'][:4]) or 'none named'))
W('\nTop controllers across the fleet:\n')
allc=[(c,n,a) for a in m for c,n in m[a]['newman']['_miss_all']]
for c,n,a in sorted(allc,key=lambda x:-x[1])[:10]: W('- %s: %s, %d routes'%(a,c,n))
W('\nZero or near zero: versioniq (%d of %d, only 3 own-app requests), thematiq is small (20 routes) and fully hit.\n'%(next(a for a in new['apps'] if a['app']=='versioniq')['newman']['api_routes_hit_ci_run_collection'],next(a for a in new['apps'] if a['app']=='versioniq')['newman']['routes_api']))
W('### Playwright\n')
W('Ranked by uncovered scenarios (excluded ones are a separate pile: 57% of all scenarios, still the largest lever per Ruben\'s rule that an exclude with a UI becomes a real test).\n')
W('| rank | app | uncovered | excluded | covered thinly | biggest uncovered specs |\n|---|---|---|---|---|---|')
r=sorted(new['apps'],key=lambda a:-a['playwright']['uncovered'])
for i,a in enumerate(r[:10],1):
    p=a['playwright'];W('| %d | %s | %d | %d | %d | %s |'%(i,a['app'],p['uncovered'],p['excluded'],p['covered_thinly'],', '.join('%s %d'%tuple(x) for x in p['top_uncovered_specs'][:3])))
W('\nTop specs across the fleet (uncovered scenarios):\n')
al=[(s,n,a) for a in m for s,n in m[a]['playwright']['_uncov_specs']]
for s,n,a in sorted(al,key=lambda x:-x[1])[:15]: W('- %s / %s: %d'%(a,s,n))
W('\nThinly covered (presence-only evidence) to fix, by app: '+', '.join('%s %d'%(a['app'],a['playwright']['covered_thinly']) for a in sorted(new['apps'],key=lambda a:-a['playwright']['covered_thinly']) if a['playwright']['covered_thinly'])+'.')
open(S+'DELTA-2026-12-10.md','w').write('\n'.join(o)+'\n')
