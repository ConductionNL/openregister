# ab2.py <rounds>: alternate each request between :8081 (A) and :8082 (B); report per-URL median CPU (php-fpm getrusage) and wall
import json, subprocess, sys, time, urllib.request, statistics, collections
d = json.load(open('/srv/perf/dash-reads.json')); body = open('/srv/perf/body.json','rb').read()
H = {'Cookie': d['cookie'], 'requesttoken': d['tok'], 'OCS-APIREQUEST': 'true', 'Content-Type': 'application/json'}
urls = [('GET','/status.php'),('GET','/ocs/v2.php/apps/user_status/api/v1/user_status'),('GET','/apps/openregister/api/v1/schemas'),('GET','/apps/dossiq/api/settings'),('GET','/index.php/apps/dossiq/cases'),('GET','/index.php/apps/openregister/registers'),('POST','/apps/openregister/api/v1/objects/reads')]
rounds = int(sys.argv[1]) if len(sys.argv) > 1 else 30
open('/tmp/cpu.log','w').close()
wall = collections.defaultdict(list)
for r in range(rounds):
  for m,u in urls:
    order = ('8081','8082') if r % 2 == 0 else ('8082','8081')
    for port in order:
      req = urllib.request.Request(f'http://localhost:{port}{u}', data=body if m=='POST' else None, headers=H, method=m)
      t=time.perf_counter(); urllib.request.urlopen(req).read(); wall[(port,u)].append((time.perf_counter()-t)*1000)
cpu = collections.defaultdict(list); tag = {}
for line in open('/tmp/cpu.log'):
  port, cfg, u, c = line.split(); cpu[(port,u)].append(float(c)); tag[port]=cfg
print('A', tag.get('8081'), ' B', tag.get('8082'))
tA=tB=0
for m,u in urls:
  a=statistics.median(cpu[('8081',u)][2:]); b=statistics.median(cpu[('8082',u)][2:]); tA+=a; tB+=b
  print(f'{u[:48]:48s} cpu A {a:6.2f}  B {b:6.2f}  ({b-a:+.2f})   wall A {statistics.median(wall[("8081",u)]):6.1f} B {statistics.median(wall[("8082",u)]):6.1f}')
print(f'sum of medians cpu A {tA:.1f} B {tB:.1f} ({(tB-tA)/tA*100:+.1f}%)')
