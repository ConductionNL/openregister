import json,collections
R='/home/rubenlinde/sig-lanes/cov-measure/'; S='/home/rubenlinde/sig-lanes/il3/state/cov/'
new=json.load(open(R+'out/measure.json')); old=json.load(open(S+'coverage.json'))
oa={a['app']:a for a in old['apps']}
def fleet(apps):
    p=[a['phpunit'] for a in apps]; n=[a['newman'] for a in apps]; w=[a['playwright'] for a in apps]
    lib=sum(x['lib_php_files'] for x in p)
    bw=sum(x['lib_php_files']*(x['coverage_baseline_line_pct'] or 0) for x in p)/lib
    return {'phpunit':{'lib':lib,'unref':sum(x['lib_unreferenced_by_any_test'] for x in p),'nodd':sum(x['lib_without_dedicated_XTest'] for x in p),'tests':sum(x['test_classes'] for x in p),'baseline_weighted':round(bw,1)},
     'newman':{'api':sum(x['routes_api'] for x in n),'any':sum(x['api_routes_hit_any_collection'] for x in n),'ci':sum(x['api_routes_hit_ci_run_collection'] for x in n)},
     'playwright':{k:sum(x[k] for x in w) for k in ['scenarios','covered','excluded','uncovered','covered_thinly']}}
F=fleet(new); Fx=fleet([a for a in new if a['app']!='openregister'])
newj={'measured_on':'2026-12-10','method':old['method']+'; 10 Dec: measure.py rewritten (cov-measure/measure.py, lost scratchpad tool): phpunit = committed .coverage-baseline (no pcov run), lib/tests file counts and test-reference scan; newman routes via routes2.php with /api/v1 aliases folded into /api and deduplicated, API route = url with an /api segment (so /portal/api counts), reach.py matching; playwright = gate-19 report on fresh shallow clones. spec_shape not re-measured. Comparable to 7 Dec except versioniq routes (105 deduplicated, 210 on 7 Dec).',
 'fleet':{'phpunit':F['phpunit'],'newman':F['newman'],'newman_excl_openregister':{'routes_api':Fx['newman']['api'],'api_routes_hit_any_collection':Fx['newman']['any'],'api_routes_hit_ci_run_collection':Fx['newman']['ci']},'playwright':F['playwright']},
 'apps':[]}
for a in new:
    b=json.loads(json.dumps(a))
    b['newman'].pop('_miss_all');b['playwright'].pop('_uncov_specs');b['playwright'].pop('_thin_specs');b.pop('sha')
    b['sha']=a['sha']
    newj['apps'].append(b)
json.dump(newj,open(S+'coverage-2026-12-10.json','w'),indent=1)
json.dump(newj,open(S+'coverage.json','w'),indent=1)
# fleet old
of=old['fleet']; print(json.dumps(of['phpunit']),json.dumps(F['phpunit']));print(of['newman'],F['newman']);print(of['newman_excl_openregister'],newj['fleet']['newman_excl_openregister']);print(of['playwright'],F['playwright'])
