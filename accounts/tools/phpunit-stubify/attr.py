import re,sys,subprocess
d=sys.argv[1]
r=subprocess.run(['vendor/bin/phpunit','--no-coverage','--colors=never','-c','phpunit-unit.xml',d,'--display-notices','--display-phpunit-notices'],capture_output=True,text=True).stdout
sec=r.split('PHPUnit notices:')[1:]
classes=set()
for x in sec: classes|=set(re.findall(r'^\d+\) ([\w\\]+)::',x,re.M))
for c in classes:
    rel='tests/Unit/'+c.split('Tests\\Unit\\')[1].replace('\\','/')+'.php'
    cn=c.split('\\')[-1]
    s=open(rel).read()
    m=re.search(r'\n((?:#\[[^\n]*\]\n)*)((?:final |abstract )?class '+cn+r'\b)',s)
    if not m or 'AllowMockObjectsWithoutExpectations' in m.group(1): continue
    s=s[:m.start(2)]+'#[AllowMockObjectsWithoutExpectations]\n'+s[m.start(2):]
    imp='use PHPUnit\\Framework\\Attributes\\AllowMockObjectsWithoutExpectations;\n'
    if imp not in s:
        mm=re.search(r'use PHPUnit\\Framework\\',s)
        s=s[:mm.start()]+imp+s[mm.start():] if mm else s.replace('\nuse ','\n'+imp+'use ',1)
    open(rel,'w').write(s); print('attr',rel)
