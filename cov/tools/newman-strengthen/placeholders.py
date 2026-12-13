# placeholders.py <app_dir>...: routes whose {placeholder} is not a parameter of the action they name (cov-newman-d1, 13 Dec 2026).
# Nextcloud binds a path segment to the argument of the same name; a mismatch leaves a required argument unbound
# and every call gets the framework's bare 400 (stackiq#2703). Placeholders with a route default are skipped.
import re,sys,glob
for app in sys.argv[1:]:
    rp=app+'/appinfo/routes.php'
    try: src=open(rp).read()
    except Exception: continue
    for m in re.finditer(r"\[\s*'name'\s*=>\s*'(\w+)#(\w+)'\s*,\s*'url'\s*=>\s*'([^']+)'(.*?)\]\s*,?\s*(?=\n|\[|//)",src):
        ctl,meth,url,rest=m.groups()
        ph=re.findall(r'\{(\w+)\}',url)
        if not ph: continue
        dm=re.search(r"'defaults'\s*=>\s*\[([^\]]*)\]",rest); defs=set(re.findall(r"'(\w+)'\s*=>",dm.group(1))) if dm else set()
        cn=''.join(w[0].upper()+w[1:] for w in ctl.split('_'))+'Controller.php'
        g=glob.glob(app+'/lib/**/'+cn,recursive=True)
        if not g: print(f'{app}: {ctl}#{meth} {url}: ?controller'); continue
        s=open(g[0]).read(); sm=re.search(r'public function '+meth+r'\s*\(([^)]*)\)',s)
        if not sm: print(f'{app}: {ctl}#{meth} {url}: ?method'); continue
        params=re.findall(r'\$(\w+)',sm.group(1))
        req=[re.search(r'\$(\w+)',a).group(1) for a in sm.group(1).split(',') if '$' in a and '=' not in a and not a.strip().startswith('?')]
        bad=[p for p in ph if p not in params and p not in defs]
        unbound=[p for p in req if p not in ph]
        if bad and unbound: print(f'{app}: {ctl}#{meth} {url}: {bad} unbound while required {unbound} is not in the URL ({", ".join(params)})')
