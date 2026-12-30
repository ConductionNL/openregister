import re,sys
FN=re.compile(r'^[ \t]*(?:(?:public|private|protected|static|final)\s+)*function\s+\w+\s*\(',re.M)
def topn(a):
    d=0;n=1
    for c in a:
        if c in '([{': d+=1
        elif c in ')]}': d-=1
        elif c==',' and d==0: n+=1
    return n
def conv(path):
    s=open(path).read(); o=s
    if 'createMock(' not in s: return False
    A=r'((?:[^()]|\((?:[^()]|\([^()]*\))*\))*)'
    def posargs(a):
        parts=[];d=0;cur=''
        for c in a:
            if c in '([{': d+=1
            elif c in ')]}': d-=1
            if c==',' and d==0: parts.append(cur);cur=''
            else: cur+=c
        parts.append(cur)
        return ', '.join(re.sub(r'^\s*\w+:(?!:)\s*','',x).strip() for x in parts)
    s=re.sub(r"(\$this->\w+|\$\w+)(\s*->\s*method\('\w+'\))(\s*)->\s*with\("+A+r"\)\s*->\s*willReturn\("+A+r"\)", lambda m: (m.group(1)+m.group(2)+m.group(3)+('->willReturnCallback(fn (mixed ...$args): mixed => array_slice($args, 0, '+str(topn(posargs(m.group(4))))+') == ['+posargs(m.group(4))+'] ? '+m.group(5).strip()+' : null)' if 'new ' in posargs(m.group(4)) else '->willReturnMap([['+posargs(m.group(4))+', '+m.group(5).strip()+']])')) if posargs(m.group(4)) else m.group(0), s)
    # chunk boundaries
    starts=[m.start() for m in FN.finditer(s)]
    def chunk(pos):
        a=0;b=len(s)
        for i,st in enumerate(starts):
            if st<=pos: a=st; b=starts[i+1] if i+1<len(starts) else len(s)
        return s[a:b]
    out=[];pos=0;stubbed=set()
    for l in s.split('\n'):
        m=re.match(r'^(\s*)(\$this->(\w+)|\$(\w+))\s*=\s*\$this->createMock\(',l)
        if m:
            ref=m.group(2); scope=s if m.group(3) else chunk(pos)
            if not re.search(r'return\b[^;]*'+re.escape(ref)+r'\b[^;]*;',scope) and not re.search(re.escape(ref)+r'\s*->\s*expects\(',scope) and not re.search(re.escape(ref)+r'\s*->\s*method\([^)]*\)\s*->\s*with',scope):
                l=l.replace('createMock(','createStub(')
                if m.group(3): stubbed.add(m.group(3))
        elif 'createMock(' in l and not re.search(r'createMock\([^;]*\)\s*->\s*(expects|method)',l):
            l=l.replace('createMock(','createStub(')
        out.append(l); pos+=len(l)+1
    s='\n'.join(out)
    # with() without expects()
    for ref in set(re.findall(r'(\$this->\w+|\$\w+)\s*->\s*method\(',s)):
        def fix(m):
            end=s.find(';',m.end())
            if '->with' in s[m.end():end]:
                seg=s[m.end():end]; cm=re.search(r'willReturnOnConsecutiveCalls\(',seg)
                cnt='once()'
                if cm:
                    q=cm.end();dd=1;k=q
                    while dd and k<len(seg):
                        dd+=(seg[k] in '([{')-(seg[k] in ')]}');k+=1
                    cnt='exactly(%d)'%topn(seg[q:k-1])
                return m.group(1)+m.group(2)+'->expects($this->'+cnt+')'+m.group(2)+'->method('
            return m.group(0)
        s=re.sub('('+re.escape(ref)+r')(\s*)->method\(',fix,s)
    for p in stubbed:
        s=re.sub(r'(&)MockObject(\s+\$'+p+r'\b)',r'\1Stub\2',s)
        s=re.sub(r'(@var\s+[\w\\|]+&)MockObject((?:[^\n]*\n)*?\s*(?:private|protected|public)[^\n]*\$'+p+r'\b)',r'\1Stub\2',s)
    need=bool(re.search(r'&Stub\b',s))
    if need and 'MockObject\\Stub;' not in s:
        if 'use PHPUnit\\Framework\\MockObject\\MockObject;' in s:
            s=s.replace('use PHPUnit\\Framework\\MockObject\\MockObject;','use PHPUnit\\Framework\\MockObject\\MockObject;\nuse PHPUnit\\Framework\\MockObject\\Stub;',1)
        else:
            s=s.replace('use PHPUnit\\Framework\\TestCase;','use PHPUnit\\Framework\\MockObject\\Stub;\nuse PHPUnit\\Framework\\TestCase;',1)
    if not re.search(r'\bMockObject\b',s.replace('use PHPUnit\\Framework\\MockObject\\MockObject;','')):
        s=s.replace('use PHPUnit\\Framework\\MockObject\\MockObject;\n','',1)
    if s!=o: open(path,'w').write(s); return True
    return False
for p in sys.argv[1:]:
    if conv(p): print('changed',p)
