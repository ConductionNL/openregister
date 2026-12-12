# splice.py <repo> <file>... : the files were rewritten by strengthen.py (json.dump); restore the HEAD text
# and splice only the appended test lines into it, keeping the original formatting byte for byte elsewhere.
import json,subprocess,sys,re
class L(list): pass
def parse(s,i=0):
    def ws(i):
        while s[i] in ' \t\r\n': i+=1
        return i
    def val(i):
        i=ws(i); c=s[i]
        if c=='{':
            d={}; i=ws(i+1)
            if s[i]=='}': return d,i+1
            while True:
                k,i=val(i); i=ws(i); assert s[i]==':'; v,i=val(i+1); d[k]=v; i=ws(i)
                if s[i]==',': i+=1; continue
                assert s[i]=='}'; return d,i+1
        if c=='[':
            a=L(); i=ws(i+1)
            if s[i]==']': a.end=i; return a,i+1
            while True:
                v,i=val(i); a.append(v); i=ws(i)
                if s[i]==',': i+=1; continue
                assert s[i]==']'; a.end=i; a.lastend=prev[0]; return a,i+1
        if c=='"':
            j=i+1
            while s[j]!='"':
                j+= 2 if s[j]=='\\' else 1
            prev[0]=j+1; return json.loads(s[i:j+1]),j+1
        m=re.compile(r'-?[0-9.eE+-]+|true|false|null').match(s,i); prev[0]=m.end(); return json.loads(m.group()),m.end()
    prev=[0]
    return val(i)[0]
def walk(items):
    for it in items:
        if 'item' in it: yield from walk(it['item'])
        else: yield it
def texec(r):
    for e in r.get('event',[]):
        if e.get('listen')=='test': return e['script'].get('exec')
repo=sys.argv[1]
for f in sys.argv[2:]:
    old=subprocess.run(['git','-C',repo,'show','HEAD:'+f],capture_output=True,text=True).stdout
    new=json.load(open(f'{repo}/{f}'))
    po=parse(old); asc='\\u' in old
    ins=[]
    for o,n in zip(walk(po['item']),walk(new['item'])):
        oe,ne=texec(o),texec(n)
        if oe is None or ne is None or len(ne)==len(oe): continue
        assert list(ne[:len(oe)])==list(oe), o.get('name')
        add=ne[len(oe):]
        # indent of the last element line
        ls=old.rfind('\n',0,oe.end)
        lastline_start=old.rfind('\n',0,oe.lastend)+1
        ind=re.match(r'[ \t]*',old[lastline_start:]).group()
        multiline = old[lastline_start:oe.lastend].strip().startswith('"')
        if multiline:
            txt=''.join(',\n'+ind+json.dumps(x,ensure_ascii=asc) for x in add)
        else:
            txt=''.join(', '+json.dumps(x,ensure_ascii=asc) for x in add)
        ins.append((oe.lastend,txt))
    for pos,txt in sorted(ins,reverse=True):
        old=old[:pos]+txt+old[pos:]
    assert json.loads(old)==new, f
    open(f'{repo}/{f}','w').write(old)
    print(f, len(ins), 'requests spliced')
